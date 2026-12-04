<?php

use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const array PERMISSIONS = ['gestionar-pagos', 'ver-pagos'];

    /**
     * SPEC-022 PAG-R01.2 & ADR 0019: grants gestionar-pagos (Administrador) and
     * ver-pagos (Administrador, Director) to existing institutions and adds the
     * 'billing' category to notifications.
     */
    public function up(): void
    {
        Institution::query()->each(
            fn (Institution $institution) => RolePermissionSeeder::seedForInstitution($institution),
        );

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_category_known');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_category_known CHECK (category IN ('calendar', 'attendance', 'report_card', 'summons', 'announcement', 'billing'))");
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Remove billing notifications across tenants before narrowing the constraint back.
        DB::statement("DELETE FROM notifications WHERE category = 'billing'");
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_category_known');
        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_category_known CHECK (category IN ('calendar', 'attendance', 'report_card', 'summons', 'announcement'))");
    }
};

