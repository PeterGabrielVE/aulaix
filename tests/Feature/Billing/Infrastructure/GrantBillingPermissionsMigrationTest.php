<?php

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * SPEC-022 PAG-R01.2 & ADR 0019: verifies reversible migration granting
 * gestionar-pagos (Administrador) and ver-pagos (Administrador, Director)
 * to existing institutions and enabling 'billing' notifications category.
 */
test('grants billing permissions to existing institutions, enables billing notification category and rolls back cleanly', function () {
    $institution = tenant(['subdomain' => 'bill-perm-mig', 'type' => 'privada']);
    RolePermissionSeeder::seedForInstitution($institution);

    $migration = require database_path('migrations/2026_12_03_000001_add_billing_permissions_and_notification_category.php');

    $migration->down();
    expect(Permission::query()->whereIn('name', ['gestionar-pagos', 'ver-pagos'])->count())->toBe(0);

    $migration->up();

    app(PermissionRegistrar::class)->setPermissionsTeamId($institution->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $admin = Role::query()->where('institution_id', $institution->id)->where('name', 'Administrador')->firstOrFail();
    $director = Role::query()->where('institution_id', $institution->id)->where('name', 'Director')->firstOrFail();
    $coordinator = Role::query()->where('institution_id', $institution->id)->where('name', 'Coordinador')->firstOrFail();
    $teacher = Role::query()->where('institution_id', $institution->id)->where('name', 'Docente')->firstOrFail();
    $guardian = Role::query()->where('institution_id', $institution->id)->where('name', 'Representante')->firstOrFail();
    $student = Role::query()->where('institution_id', $institution->id)->where('name', 'Estudiante')->firstOrFail();

    expect($admin->hasPermissionTo('gestionar-pagos'))->toBeTrue()
        ->and($admin->hasPermissionTo('ver-pagos'))->toBeTrue()
        ->and($director->hasPermissionTo('ver-pagos'))->toBeTrue()
        ->and($director->hasPermissionTo('gestionar-pagos'))->toBeFalse()
        ->and($coordinator->hasPermissionTo('ver-pagos'))->toBeFalse()
        ->and($teacher->hasPermissionTo('ver-pagos'))->toBeFalse()
        ->and($guardian->hasPermissionTo('ver-pagos'))->toBeFalse()
        ->and($student->hasPermissionTo('ver-pagos'))->toBeFalse();

    // Verify 'billing' notification category is accepted by PostgreSQL CHECK constraint.
    $user = userWithRole($institution, 'Administrador', ['email' => 'mig-bill@correo.ve']);
    useTenant($institution);
    $notifId = DB::table('notifications')->insertGetId([
        'recipient_account_id' => $user->id,
        'category' => 'billing',
        'title' => 'Prueba pagos',
        'body' => 'Categoría billing habilitada',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    expect($notifId)->toBeGreaterThan(0);

    // Roll back and restore cleanly.
    $migration->down();
    expect(Permission::query()->whereIn('name', ['gestionar-pagos', 'ver-pagos'])->count())->toBe(0);
    $migration->up();
    expect(Permission::query()->whereIn('name', ['gestionar-pagos', 'ver-pagos'])->count())->toBe(2);
});

