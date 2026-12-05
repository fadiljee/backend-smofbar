<?php

namespace Tests\Unit;

use App\Http\Middleware\SecurityHeaders;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeImporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

class SecurityAndResourceTest extends TestCase
{
    public function test_security_headers_middleware_sets_hardening_headers(): void
    {
        $middleware = new SecurityHeaders;
        $request = Request::create('/api/me', 'GET');

        $response = $middleware->handle($request, fn () => new Response('ok'));

        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertNotNull($response->headers->get('Permissions-Policy'));
    }

    public function test_user_fillable_blocks_privilege_escalation_fields(): void
    {
        $fillable = (new User)->getFillable();

        $this->assertNotContains('is_super_admin', $fillable);
        $this->assertNotContains('is_active', $fillable);
        $this->assertNotContains('must_change_password', $fillable);
        $this->assertNotContains('locked_until', $fillable);
    }

    public function test_csv_importer_neutralizes_formula_injection(): void
    {
        $importer = new EmployeeImporter;

        $this->assertSame("'=cmd|' /C calc'!A0", $importer->sanitizeCsvCell("=cmd|' /C calc'!A0"));
        $this->assertSame("'+SUM(A1:A2)", $importer->sanitizeCsvCell('+SUM(A1:A2)'));
        $this->assertSame("'-1+1", $importer->sanitizeCsvCell('-1+1'));
        $this->assertSame("'@HYPERLINK", $importer->sanitizeCsvCell('@HYPERLINK'));
        $this->assertSame('Budi Santoso', $importer->sanitizeCsvCell('Budi Santoso'));
    }

    public function test_employee_resource_masks_private_fields_for_regular_user_and_exposes_for_super_admin(): void
    {
        $employee = new Employee([
            'nip' => '199001012015011001',
            'name' => 'Budi Santoso',
            'email' => 'budi@bps.go.id',
            'position' => 'Statistisi',
            'status' => 'pns',
            'phone' => '08123456789',
        ]);

        $regularUser = new User;
        $regularUser->setRelation('teams', collect());
        $regularRequest = Request::create('/api/employees', 'GET');
        $regularRequest->setUserResolver(fn () => $regularUser);

        $regularPayload = (new EmployeeResource($employee))->resolve($regularRequest);
        $this->assertArrayNotHasKey('nip', $regularPayload);
        $this->assertArrayNotHasKey('email', $regularPayload);
        $this->assertArrayNotHasKey('phone', $regularPayload);
        $this->assertSame('Budi Santoso', $regularPayload['name']);

        $superAdmin = (new User)->forceFill(['is_super_admin' => true]);
        $superRequest = Request::create('/api/employees', 'GET');
        $superRequest->setUserResolver(fn () => $superAdmin);

        $superPayload = (new EmployeeResource($employee))->resolve($superRequest);
        $this->assertSame('199001012015011001', $superPayload['nip']);
        $this->assertSame('budi@bps.go.id', $superPayload['email']);
        $this->assertSame('08123456789', $superPayload['phone']);
    }
}
