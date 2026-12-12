<?php

/*
 * Copyright 2020 BibLibre
 *
 * This file is part of CAS.
 *
 * CAS is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * CAS is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with CAS.  If not, see <https://www.gnu.org/licenses/>.
 */

namespace CAS\Controller;

use CAS\Entity\CasUser;
use CAS\Session\TicketStorage;
use Doctrine\ORM\EntityManager;
use Omeka\Entity\User;
use Omeka\Module\Manager as ModuleManager;
use Omeka\Permissions\Acl;
use Laminas\Authentication\AuthenticationService;
use Laminas\Http\Client as HttpClient;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\Session\Container;
use Laminas\Uri\UriFactory;

class LoginController extends AbstractActionController
{
    protected $httpClient;
    protected $entityManager;
    protected $authenticationService;
    protected $ticketStorage;
    protected ModuleManager $moduleManager;

    public function __construct(HttpClient $httpClient, EntityManager $entityManager, AuthenticationService $authenticationService, TicketStorage $ticketStorage, ModuleManager $moduleManager)
    {
        $this->httpClient = $httpClient;
        $this->entityManager = $entityManager;
        $this->authenticationService = $authenticationService;
        $this->ticketStorage = $ticketStorage;
        $this->moduleManager = $moduleManager;
    }

    public function loginAction()
    {
        $redirectUrl = $this->params()->fromQuery('redirect_url');
        if (isset($redirectUrl)) {
            $session = Container::getDefaultManager()->getStorage();
            $session->offsetSet('redirect_url', $redirectUrl);
        }

        $casUrl = UriFactory::factory(sprintf('%s/login', $this->getCasUrlSetting()));
        $query = [
            'service' => $this->getServiceUrl(),
        ];

        $gateway = $this->params()->fromQuery('gateway');
        if ($gateway) {
            $query['gateway'] = 'true';
        }

        $casUrl->setQuery($query);

        return $this->redirect()->toUrl($casUrl->toString());
    }

    public function validateAction()
    {
        $sessionManager = Container::getDefaultManager();
        $ticket = $this->params()->fromQuery('ticket');
        if ($ticket) {
            $response = $this->serviceValidate($ticket);
            if (!$response->isOk()) {
                $this->logger()->err('CAS ticket validation failed. CAS Server response: ' . $response->renderStatusLine());
                $this->messenger()->addError($this->translate('Failed to validate CAS ticket'));
                return $this->redirect()->toRoute('login');
            }

            $body = $response->getBody();
            $xml = simplexml_load_string($body, 'SimpleXMLElement', 0, 'http://www.yale.edu/tp/cas');
            $casResponse = json_decode(json_encode($xml), true);
            if (!isset($casResponse['authenticationSuccess'])) {
                $this->logger()->err('CAS ticket validation failed. CAS Server response: ' . $body);
                $this->messenger()->addError($this->translate('Failed to validate CAS ticket'));
                return $this->redirect()->toRoute('login');
            }

            $cas = $casResponse['authenticationSuccess'];

            $user = $this->getUser($cas);
            if (!$user) {
                $this->messenger()->addError($this->translate('User account not found. Contact administrator to create an account.'));
                $logoutRedirectService = trim((string) $this->settings()->get('cas_logout_redirect_service'));
                if ($logoutRedirectService) {
                    return $this->redirect()->toUrl($logoutRedirectService);
                }
                return $this->redirect()->toRoute('top');
            }
            if (!$user->isActive()) {
                $this->messenger()->addError($this->translate('User is inactive'));
                return $this->redirect()->toRoute('login');
            }

            $sessionManager->regenerateId();

            $sessionManager->start();
            $sessionId = $sessionManager->getId();
            $this->ticketStorage->store($ticket, $sessionId);

            $this->authenticationService->getStorage()->write($user);
            $this->getEventManager()->trigger('cas.user.login', $user, [
                'user' => $cas['user'],
                'attributes' => $cas['attributes'] ?? [],
            ]);

            $session = $sessionManager->getStorage();
            $storedTickets = $session->offsetExists('cas_service_tickets')
                ? (array) $session->offsetGet('cas_service_tickets')
                : [];
            if (!in_array($ticket, $storedTickets, true)) {
                $storedTickets[] = $ticket;
                $session->offsetSet('cas_service_tickets', $storedTickets);
            }
        }

        $session = $sessionManager->getStorage();
        if ($redirectUrl = $session->offsetGet('redirect_url')) {
            return $this->redirect()->toUrl($redirectUrl);
        }

        if ($this->userIsAllowed('Omeka\Controller\Admin\Index', 'browse')) {
            return $this->redirect()->toRoute('admin');
        }

        return $this->redirect()->toRoute('top');
    }

    protected function serviceValidate($ticket)
    {
        $serviceValidateUrl = $this->getCasUrlSetting() . '/serviceValidate';
        $httpClient = $this->httpClient;
        $httpClient->reset();
        $httpClient->setUri($serviceValidateUrl);
        $httpClient->setParameterGet([
            'service' => $this->getServiceUrl(),
            'ticket' => $ticket,
        ]);

        return $httpClient->send();
    }

    /**
     * Retrieves or creates an Omeka user based on CAS authentication data.
     *
     * This method handles the user lookup/creation logic for CAS authentication:
     * - Extracts user identifier, name, and email from CAS attributes
     * - Finds existing CAS user mapping or creates a new one
     * - Optionally updates user attributes on each login if configured
     *
     * @param array $cas The CAS authentication success response containing 'user' and 'attributes'
     * @return User|null The Omeka user entity, or null if user creation is disabled and no matching user exists
     * @throws \Exception If user identifier cannot be found in CAS response
     */
    protected function getUser($cas)
    {
        $em = $this->entityManager;
        $events = $this->getEventManager();
        $eventArgs = [
            'user' => $cas['user'],
            'attributes' => $cas['attributes'] ?? [],
        ];

        // Extract user identifier from CAS attributes or use the default 'user' field
        $user_id_attribute = $this->settings()->get('cas_user_id_attribute');
        if ($user_id_attribute) {
            $cas_user_id = $cas['attributes'][$user_id_attribute] ?? null;
        } else {
            $cas_user_id = $cas['user'] ?? null;
        }

        if (!isset($cas_user_id)) {
            throw new \Exception(sprintf('User identifier not found in CAS response: %s', json_encode($cas)));
        }
        if (empty($cas_user_id)) {
            throw new \Exception(sprintf('User identifier empty in CAS response: %s', json_encode($cas)));
        }

        // Extract user name from CAS attributes if configured, otherwise fallback to user ID
        $user_name_attribute = $this->settings()->get('cas_user_name_attribute');
        if ($user_name_attribute && isset($cas['attributes'][$user_name_attribute])) {
            $cas_user_name = $cas['attributes'][$user_name_attribute];
        } else {
            $cas_user_name = $cas_user_id;
        }

        // Extract user email from CAS attributes if configured, otherwise fallback to user ID
        $user_email_attribute = $this->settings()->get('cas_user_email_attribute');
        if ($user_email_attribute && isset($cas['attributes'][$user_email_attribute])) {
            $cas_user_email = $cas['attributes'][$user_email_attribute];
        } else {
            $cas_user_email = $cas_user_id;
        }

        // Check if update_user_on_login option is enabled
        $updateUserOnLogin = $this->settings()->get('cas_update_user_on_login', false);

        $casUser = $em->find('CAS\Entity\CasUser', $cas_user_id);
        if (!$casUser) {
            // CAS user not found, try to find an existing Omeka user by email
            $user = $em->getRepository(User::class)->findOneBy(['email' => $cas_user_email]);
            if (!$user) {
                // No existing user found, create a new one if allowed
                $createUserOnLogin = $this->settings()->get('cas_create_user_on_login', true);
                if (!$createUserOnLogin) {
                    return null;
                }

                $user = new User();
                $user->setName($cas_user_name);
                $user->setEmail($cas_user_email);
                $user->setRole($this->settings()->get('cas_role', Acl::ROLE_RESEARCHER));
                $user->setIsActive(true);

                $events->trigger('cas.user.create.pre', $user, $eventArgs);

                if ($this->isModuleActive('Group')) {
                    $this->assignGroupsToUser($user);
                }

                $em->persist($user);
                $em->flush();

                $events->trigger('cas.user.create.post', $user, $eventArgs);
            } else {
                // Existing user found by email, optionally update attributes from CAS
                $this->updateUserAttributesIfEnabled($user, $cas_user_name, $cas_user_email, $user_name_attribute, $user_email_attribute, $updateUserOnLogin);

                $events->trigger('cas.user.update.pre', $user, $eventArgs);

                $em->persist($user);
                $em->flush();

                $events->trigger('cas.user.update.post', $user, $eventArgs);
            }

            // Create the CAS user mapping to link CAS identity with Omeka user
            $casUser = new CasUser();
            $casUser->setId($cas_user_id);
            $casUser->setUser($user);

            $em->persist($casUser);
            $em->flush();
        } else {
            // CAS user exists, get the linked Omeka user
            $user = $casUser->getUser();

            // Optionally update user attributes from CAS on every login
            $this->updateUserAttributesIfEnabled($user, $cas_user_name, $cas_user_email, $user_name_attribute, $user_email_attribute, $updateUserOnLogin);

            $events->trigger('cas.user.update.pre', $user, $eventArgs);

            $em->persist($user);
            $em->flush();

            $events->trigger('cas.user.update.post', $user, $eventArgs);
        }

        return $user;
    }

    /**
     * Updates user name and email attributes from CAS if the option is enabled.
     *
     * This method checks if the update_user_on_login setting is enabled and
     * updates the user's name and email only if:
     * - The setting is enabled
     * - The corresponding CAS attribute is configured
     * - The CAS attribute value is not null/empty
     *
     * @param User $user The Omeka user entity to update
     * @param string $cas_user_name The user name obtained from CAS attributes
     * @param string $cas_user_email The user email obtained from CAS attributes
     * @param string|null $user_name_attribute The configured CAS attribute name for user name
     * @param string|null $user_email_attribute The configured CAS attribute name for user email
     * @param bool $updateUserOnLogin Whether the update_user_on_login setting is enabled
     * @return void
     */
    protected function updateUserAttributesIfEnabled(
        User $user,
        $cas_user_name,
        $cas_user_email,
        $user_name_attribute,
        $user_email_attribute,
        $updateUserOnLogin
    ) {
        // Only proceed if update_user_on_login option is enabled
        if (!$updateUserOnLogin) {
            return;
        }

        // Update user name if the CAS attribute is configured and has a non-null value
        // We check $user_name_attribute to ensure the name came from a CAS attribute, not a fallback
        if ($user_name_attribute && !empty($cas_user_name)) {
            $user->setName($cas_user_name);
        }

        // Update user email if the CAS attribute is configured and has a non-null value
        // We check $user_email_attribute to ensure the email came from a CAS attribute, not a fallback
        if ($user_email_attribute && !empty($cas_user_email)) {
            $user->setEmail($cas_user_email);
        }
    }

    protected function getServiceUrl()
    {
        return $this->url()->fromRoute('cas/validate', [], ['force_canonical' => true]);
    }

    protected function getCasUrlSetting()
    {
        return trim($this->settings()->get('cas_url'));
    }

    protected function isModuleActive(string $moduleName): bool
    {
        if ($this->moduleManager->isRegistered($moduleName)) {
            $module = $this->moduleManager->getModule($moduleName);

            return $module->getState() === ModuleManager::STATE_ACTIVE;
        }

        return false;
    }

    protected function assignGroupsToUser(User $user): void
    {
        $groupIds = $this->settings()->get('cas_groups', []);
        foreach ($groupIds as $groupId) {
            $group = $this->entityManager->find('Group\Entity\Group', $groupId);
            if ($group) {
                $groupUser = new \Group\Entity\GroupUser($group, $user);
                $this->entityManager->persist($groupUser);
            } else {
                $this->logger()->warn(sprintf('CAS: Failed to assign user to non-existing group #%d', $groupId));
            }
        }
    }
}
