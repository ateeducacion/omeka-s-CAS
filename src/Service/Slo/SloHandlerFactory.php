<?php

namespace CAS\Service\Slo;

use CAS\Slo\SloHandler;
use CAS\Session\TicketStorage;
use Interop\Container\ContainerInterface;
use Laminas\Log\PsrLoggerAdapter;
use Laminas\ServiceManager\Factory\FactoryInterface;

class SloHandlerFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        return new SloHandler(
            $services->get(TicketStorage::class),
            new PsrLoggerAdapter($services->get('Omeka\Logger'))
        );
    }
}
