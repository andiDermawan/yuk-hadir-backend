<?php

use App\Filters\AdminWebFilter;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * @internal
 */
final class AdminWebFilterTest extends CIUnitTestCase
{
    public function testUnauthenticatedAdminRequestRedirectsToLogin(): void
    {
        session()->remove(['admin_user_id', 'admin_name', 'admin_identity']);

        $filter   = new AdminWebFilter();
        $request  = Services::incomingrequest();
        $response = $filter->before($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('admin/login', $response->getHeaderLine('Location'));
    }
}
