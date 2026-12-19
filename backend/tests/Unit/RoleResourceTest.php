<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Resources\RoleSummaryResource;
use App\Models\Role;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RoleResourceTest extends TestCase
{
    #[Test]
    public function it_serializes_role_with_camel_case_presentation_metadata_without_duplicate_name(): void
    {
        $roleCases = [
            'admin' => ['shortLabel' => 'Admin', 'badgeVariant' => 'forest'],
            'cataloger' => ['shortLabel' => 'Catalogador', 'badgeVariant' => 'emerald'],
            'librarian' => ['shortLabel' => 'Bibliotecario', 'badgeVariant' => 'copper'],
            'network_librarian' => ['shortLabel' => 'Bib. de Red', 'badgeVariant' => 'crimson'],
        ];

        foreach ($roleCases as $roleName => $expected) {
            $role = new Role;
            $role->id = 10;
            $role->name = $roleName;
            $role->display_name = 'Custom '.ucfirst($roleName);
            $role->description = 'Role description';

            $resource = new RoleSummaryResource($role);
            $serialized = $resource->toArray(Request::create('/api/v1/roles'));

            $this->assertSame(10, $serialized['id']);
            $this->assertSame($roleName, $serialized['key']);
            $this->assertArrayNotHasKey('name', $serialized);
            $this->assertSame('Custom '.ucfirst($roleName), $serialized['displayName']);
            $this->assertSame($expected['shortLabel'], $serialized['shortLabel']);
            $this->assertSame($expected['badgeVariant'], $serialized['badgeVariant']);
            $this->assertSame('Role description', $serialized['description']);
        }
    }

    #[Test]
    public function it_handles_null_resource_gracefully_with_reader_defaults(): void
    {
        $resource = new RoleSummaryResource(null);
        $serialized = $resource->toArray(Request::create('/api/v1/roles'));

        $this->assertSame(0, $serialized['id']);
        $this->assertSame('reader', $serialized['key']);
        $this->assertSame('Lector Registrado', $serialized['displayName']);
        $this->assertSame('Lector', $serialized['shortLabel']);
        $this->assertSame('stone', $serialized['badgeVariant']);
    }
}
