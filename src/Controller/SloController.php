<?php

namespace CAS\Controller;

use CAS\Slo\SloHandler;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\Mvc\Controller\AbstractActionController;

class SloController extends AbstractActionController
{
    private SloHandler $sloHandler;

    public function __construct(SloHandler $sloHandler)
    {
        $this->sloHandler = $sloHandler;
    }

    public function receiveAction()
    {
        $request = $this->getRequest();
        if ($request instanceof Request) {
            $this->sloHandler->handle($request);
        }

        return $this->acknowledge();
    }

    private function acknowledge(): Response
    {
        $response = $this->getResponse();
        if (!$response instanceof Response) {
            $response = new Response();
        }

        $response->setStatusCode(Response::STATUS_CODE_200);
        $response->setContent('');
        return $response;
    }
}
