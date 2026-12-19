<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Resources\UserDetailResource;
use App\Http\Resources\UserSummaryResource;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    #[Test]
    public function it_serializes_user_detail_in_camel_case_without_timestamps_or_redundant_foreign_keys(): void
    {
        $role = new Role;
        $role->id = 1;
        $role->name = 'admin';
        $role->display_name = 'Director General';
        $role->description = 'Administrador total';

        $branch = new Branch;
        $branch->id = 5;
        $branch->name = 'Sede Central';
        $branch->city = 'Santiago';
        $branch->address = 'Av. Libertador 1000';

        $user = new User;
        $user->id = 42;
        $user->name = 'Elena Vasquez Gomez';
        $user->email = 'elena.vasquez@folium.test';
        $user->dni = '12345678-9';
        $user->role_id = 1;
        $user->branch_id = 5;
        $user->setRelation('role', $role);
        $user->setRelation('branch', $branch);

        $serialized = (new UserDetailResource($user))->resolve(Request::create('/api/v1/users'));

        $this->assertSame(42, $serialized['id']);
        $this->assertSame('Elena Vasquez Gomez', $serialized['name']);
        $this->assertSame('Elena V.', $serialized['shortName']);
        $this->assertSame('EV', $serialized['initials']);
        $this->assertSame('elena.vasquez@folium.test', $serialized['email']);
        $this->assertSame('12345678-9', $serialized['dni']);
        $this->assertFalse($serialized['isSuspended']);
        $this->assertNull($serialized['suspendedUntil']);
        $this->assertSame('admin', $serialized['role']['key']);
        $this->assertSame('Administrador total', $serialized['role']['description']);
        $this->assertSame(5, $serialized['branch']['id']);
        $this->assertSame('Sede Central', $serialized['branch']['name']);
        $this->assertSame('Santiago', $serialized['branch']['city']);

        // Sensitive, audit, and redundant fields must never be exposed
        $this->assertArrayNotHasKey('password', $serialized);
        $this->assertArrayNotHasKey('remember_token', $serialized);
        $this->assertArrayNotHasKey('created_at', $serialized);
        $this->assertArrayNotHasKey('role_id', $serialized);
        $this->assertArrayNotHasKey('branch_id', $serialized);
    }

    #[Test]
    public function it_omits_unloaded_relations_and_detail_fields_in_user_summary(): void
    {
        $user = new User;
        $user->id = 99;
        $user->name = 'Admin';
        $user->email = 'admin@folium.test';

        $serialized = (new UserSummaryResource($user))->resolve(Request::create('/api/v1/users'));

        $this->assertSame('Admin', $serialized['shortName']);
        $this->assertSame('A', $serialized['initials']);
        $this->assertArrayNotHasKey('role', $serialized);
        $this->assertArrayNotHasKey('branch', $serialized);
        $this->assertArrayNotHasKey('suspendedUntil', $serialized);
    }
}
