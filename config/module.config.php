<?php

namespace CAS;

return [
    'controller_plugins' => [
        'factories' => [
            'cas' => Service\Mvc\Controller\Plugin\CasFactory::class,
        ]
    ],
    'controllers' => [
        'factories' => [
            'CAS\Controller\Login' => Service\Controller\LoginControllerFactory::class,
            'CAS\Controller\Slo' => Service\Controller\SloControllerFactory::class,
        ],
    ],
    'listeners' => [
        Listener\UserLogoutListener::class,
    ],
    'service_manager' => [
        'factories' => [
            'CAS\CasService' => Service\CasServiceFactory::class,
            Listener\UserLogoutListener::class => Service\Listener\UserLogoutListenerFactory::class,
            Session\TicketStorage::class => Service\Session\TicketStorageFactory::class,
            Slo\SloHandler::class => Service\Slo\SloHandlerFactory::class,
        ],
    ],
    'entity_manager' => [
        'mapping_classes_paths' => [
            dirname(__DIR__) . '/src/Entity',
        ],
        'proxy_paths' => [
            dirname(__DIR__) . '/data/doctrine-proxies',
        ],
    ],
    'form_elements' => [
        'factories' => [
            'CAS\Form\ConfigForm' => Service\Form\ConfigFormFactory::class,
        ],
    ],
    'js_translate_strings' => [
        'Log in with CAS', // @translate
    ],
    'navigation_links' => [
        'factories' => [
            'casLoginUrl' => Service\Site\Navigation\Link\CasLoginUrlFactory::class,
        ],
    ],
    'router' => [
        'routes' => [
            'cas' => [
                'type' => 'Literal',
                'options' => [
                    'route' => '/cas',
                    'defaults' => [
                        '__NAMESPACE__' => 'CAS\Controller',
                    ],
                ],
                'child_routes' => [
                    'login' => [
                        'type' => 'Literal',
                        'options' => [
                            'route' => '/login',
                            'defaults' => [
                                'controller' => 'Login',
                                'action' => 'login',
                            ],
                        ],
                    ],
                    'slo' => [
                        'type' => 'Literal',
                        'options' => [
                            'route' => '/slo',
                            'defaults' => [
                                'controller' => 'Slo',
                                'action' => 'receive',
                            ],
                        ],
                        'may_terminate' => true,
                    ],
                    'validate' => [
                        'type' => 'Literal',
                        'options' => [
                            'route' => '/validate',
                            'defaults' => [
                                'controller' => 'Login',
                                'action' => 'validate',
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'translator' => [
        'translation_file_patterns' => [
            [
                'type' => 'gettext',
                'base_dir' => dirname(__DIR__) . '/language',
                'pattern' => '%s.mo',
                'text_domain' => null,
            ],
        ],
    ],
    'view_helpers' => [
        'invokables' => [
            'casLoginUrl' => View\Helper\CasLoginUrl::class,
        ],
        'factories' => [
            'cas' => Service\View\Helper\CasFactory::class,
        ],
    ],
    'view_manager' => [
        'template_path_stack' => [
            dirname(__DIR__) . '/view',
        ],
    ],
];
