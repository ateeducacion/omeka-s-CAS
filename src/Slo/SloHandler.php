<?php

namespace CAS\Slo;

use CAS\Session\TicketStorage;
use Laminas\Http\Request;
use Laminas\Session\Container;
use Psr\Log\LoggerInterface;

/**
 * Handles CAS Single Logout (SLO) notifications.
 *
 * CAS servers send back-channel logout requests as a POST to the service URL
 * used during authentication, which for this module is the /cas/validate
 * route. The /cas/slo route is kept as an explicit endpoint as well.
 */
class SloHandler
{
    private TicketStorage $ticketStorage;
    private LoggerInterface $logger;

    public function __construct(TicketStorage $ticketStorage, LoggerInterface $logger)
    {
        $this->ticketStorage = $ticketStorage;
        $this->logger = $logger;
    }

    /**
     * Whether the request carries a CAS logout request.
     */
    public function isLogoutRequest(Request $request): bool
    {
        return $this->extractLogoutRequest($request) !== null;
    }

    public function handle(Request $request): void
    {
        $logoutRequest = $this->extractLogoutRequest($request);
        if ($logoutRequest === null) {
            $this->logger->warning('CAS SLO request received without a logoutRequest payload.');
            return;
        }

        $ticket = $this->extractSessionIndex($logoutRequest);
        if ($ticket === null) {
            $this->logger->warning('CAS SLO request received without a valid SessionIndex.');
            return;
        }

        $sessionId = $this->ticketStorage->getSessionId($ticket);
        if ($sessionId === null) {
            $this->logger->info('CAS SLO received but no matching session was found.');
            return;
        }

        if (!$this->destroySession($sessionId)) {
            return;
        }

        // Remove the mapping only once the session is gone, so a failed
        // attempt can be retried with a later SLO notification.
        $this->ticketStorage->remove($ticket);

        $this->logger->info('CAS SLO destroyed the session mapped to the received ticket.');
    }

    /**
     * Extracts a logout request from a POST.
     *
     * The back-channel SLO notification is sent as a POST, either as a
     * "logoutRequest" parameter or as a raw XML body. GET parameters are not
     * accepted because front-channel logout is not supported.
     */
    private function extractLogoutRequest(Request $request): ?string
    {
        if (!$request->isPost()) {
            return null;
        }

        $logoutRequest = $request->getPost('logoutRequest', null);
        if (is_string($logoutRequest) && trim($logoutRequest) !== '') {
            return trim($logoutRequest);
        }

        $content = trim((string) $request->getContent());
        if ($content !== '' && $this->extractSessionIndex($content) !== null) {
            return $content;
        }

        return null;
    }

    private function extractSessionIndex(string $payload): ?string
    {
        if ($payload === '' || stripos($payload, '<!DOCTYPE') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($payload);
        if ($xml === false) {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            return null;
        }

        $nodes = $xml->xpath('//*[local-name()="SessionIndex"]');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$nodes) {
            return null;
        }

        $sessionIndex = trim((string) $nodes[0]);
        return $sessionIndex !== '' ? $sessionIndex : null;
    }

    /**
     * Destroys the session identified by its id.
     *
     * The session manager of the current request is not necessarily the
     * session that must be destroyed, so only the save handler is used.
     */
    private function destroySession(string $sessionId): bool
    {
        $sessionManager = Container::getDefaultManager();
        $saveHandler = $sessionManager->getSaveHandler();

        if (!$saveHandler || !method_exists($saveHandler, 'destroy')) {
            $this->logger->warning('CAS SLO could not destroy the mapped session: the session save handler does not support destroying a session by id.');
            return false;
        }

        try {
            $destroyed = $saveHandler->destroy($sessionId);
        } catch (\Throwable $e) {
            $this->logger->error(sprintf('CAS SLO failed to destroy the mapped session (%s).', get_class($e)));
            return false;
        }

        if ($destroyed === false) {
            $this->logger->warning('CAS SLO could not destroy the mapped session.');
            return false;
        }

        return true;
    }
}
