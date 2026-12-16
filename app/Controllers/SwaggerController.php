<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Serves interactive Swagger UI and the synced OpenAPI 3.0.3 YAML specification.
 */
class SwaggerController extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->response
            ->setStatusCode(200)
            ->setContentType('text/html', 'utf-8')
            ->setBody(view('swagger_ui', [
                'specUrl' => '/docs/openapi.yaml',
            ]));
    }

    public function spec(): ResponseInterface
    {
        $specPath = ROOTPATH . 'docs' . DIRECTORY_SEPARATOR . 'openapi.yaml';
        if (! is_file($specPath)) {
            return $this->response
                ->setStatusCode(404)
                ->setContentType('text/plain', 'utf-8')
                ->setBody('OpenAPI specification file not found.');
        }

        $yaml = file_get_contents($specPath);
        if ($yaml === false) {
            return $this->response
                ->setStatusCode(500)
                ->setContentType('text/plain', 'utf-8')
                ->setBody('Unable to read OpenAPI specification file.');
        }

        return $this->response
            ->setStatusCode(200)
            ->setContentType('application/yaml', 'utf-8')
            ->setHeader('Cache-Control', 'no-cache, must-revalidate')
            ->setBody($yaml);
    }
}
