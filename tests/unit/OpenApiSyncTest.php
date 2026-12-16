<?php

use App\Controllers\SwaggerController;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * Verifies 100% route parity between backend API routes and docs/openapi.yaml.
 *
 * @internal
 */
final class OpenApiSyncTest extends CIUnitTestCase
{
    public function testOpenApiSpecMatchesAllBackendApiRoutes(): void
    {
        $specPath = ROOTPATH . 'docs' . DIRECTORY_SEPARATOR . 'openapi.yaml';
        $this->assertFileExists($specPath);

        $yamlContent = file_get_contents($specPath);
        $this->assertIsString($yamlContent);
        $this->assertStringStartsWith('openapi: 3.0.3', trim($yamlContent));

        $routes = Services::routes(false);
        $routes->loadRoutes();

        $backendRoutes = [];
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $verb) {
            foreach (array_keys($routes->getRoutes($verb)) as $uri) {
                $path = '/' . ltrim((string) $uri, '/');
                if (! str_starts_with($path, '/api/')) {
                    continue;
                }

                $normalized      = preg_replace('/\([^)]+\)/', '{param}', $path) ?? $path;
                $backendRoutes[] = $verb . ' ' . $normalized;
            }
        }

        sort($backendRoutes);
        $backendRoutes = array_values(array_unique($backendRoutes));

        $openApiRoutes = $this->extractOpenApiRoutes($yamlContent);

        $this->assertCount(74, $backendRoutes);
        $this->assertSame($backendRoutes, $openApiRoutes);
    }

    public function testSwaggerUiControllerAndViewExist(): void
    {
        $this->assertTrue(class_exists(SwaggerController::class));
        $this->assertFileExists(APPPATH . 'Views' . DIRECTORY_SEPARATOR . 'swagger_ui.php');

        $routes = Services::routes(false);
        $routes->loadRoutes();
        $getRoutes = $routes->getRoutes('GET');

        $this->assertArrayHasKey('docs', $getRoutes);
        $this->assertArrayHasKey('swagger', $getRoutes);
        $this->assertArrayHasKey('docs/openapi.yaml', $getRoutes);
    }

    /**
     * @return list<string>
     */
    private function extractOpenApiRoutes(string $yaml): array
    {
        $lines       = preg_split('/\R/', $yaml) ?: [];
        $inPaths     = false;
        $currentPath = null;
        $endpoints   = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (preg_match('/^([a-zA-Z0-9_-]+):\s*(?:#.*)?$/', $line, $m)) {
                if ($m[1] === 'paths') {
                    $inPaths = true;
                    continue;
                }
                if ($inPaths) {
                    break;
                }
            }

            if (! $inPaths) {
                continue;
            }

            if (preg_match('/^  (\/[^:\s]+):\s*(?:#.*)?$/', $line, $m)) {
                $currentPath = preg_replace('/\{[^}]+\}/', '{param}', $m[1]) ?? $m[1];
                continue;
            }

            if ($currentPath !== null && preg_match('/^    (get|post|put|patch|delete):\s*(?:#.*)?$/i', $line, $m)) {
                $endpoints[] = strtoupper($m[1]) . ' ' . $currentPath;
            }
        }

        sort($endpoints);

        return array_values(array_unique($endpoints));
    }
}
