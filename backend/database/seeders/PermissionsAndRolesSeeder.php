<?php

namespace Database\Seeders;

use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionsAndRolesSeeder extends Seeder
{
    public const ALL_PERMISSIONS = [
        'dashboard.view',
        'clients.view',
        'clients.view.own',
        'clients.create',
        'clients.edit',
        'clients.edit.own',
        'clients.delete',
        'inbody.upload',
        'programs.manage',
        'programs.manage.own',
        'chat.reply',
        'chat.reply.own',
        'chat.toggle',
        'auto_rules.manage',
        'broadcasts.send',
        'diets.manage',
        'packages.manage',
        'articles.manage',
        'staff.manage',
        'usage.view',
        'settings.manage',
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::ALL_PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'staff']);
        }

        $owner = Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'staff']);
        $owner->syncPermissions(self::ALL_PERMISSIONS);

        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'staff']);
        $admin->syncPermissions([
            'dashboard.view', 'clients.view', 'clients.create', 'clients.edit',
            'inbody.upload', 'programs.manage', 'chat.reply', 'chat.toggle',
            'auto_rules.manage', 'broadcasts.send', 'diets.manage', 'packages.manage', 'articles.manage',
            'usage.view',
        ]);

        $expert = Role::firstOrCreate(['name' => 'expert', 'guard_name' => 'staff']);
        $expert->syncPermissions([
            'dashboard.view', 'clients.view.own', 'clients.edit.own',
            'inbody.upload', 'programs.manage.own', 'chat.reply.own', 'chat.toggle',
        ]);

        $reception = Role::firstOrCreate(['name' => 'reception', 'guard_name' => 'staff']);
        $reception->syncPermissions([
            'dashboard.view', 'clients.view', 'clients.create', 'inbody.upload',
        ]);

        $content = Role::firstOrCreate(['name' => 'content', 'guard_name' => 'staff']);
        $content->syncPermissions(['dashboard.view', 'articles.manage']);

        $staffAccounts = [
            ['username' => 'm.heidari', 'name' => 'ملیحه حیدری', 'mobile' => '09120000001', 'password' => 'Heidari@2026', 'role' => 'owner', 'is_owner' => true],
            ['username' => 'admin', 'name' => 'سارا رضایی (مدیر داخلی)', 'mobile' => '09120000002', 'password' => 'Admin@2026', 'role' => 'admin', 'is_owner' => false],
            ['username' => 'expert.1', 'name' => 'دکتر نگار شریفی', 'mobile' => '09120000003', 'password' => 'Expert@2026', 'role' => 'expert', 'is_owner' => false],
            ['username' => 'expert.2', 'name' => 'دکتر امیر کاظمی', 'mobile' => '09120000004', 'password' => 'Expert@2026', 'role' => 'expert', 'is_owner' => false],
            ['username' => 'reception', 'name' => 'هانیه مرادی (پذیرش)', 'mobile' => '09120000005', 'password' => 'Reception@2026', 'role' => 'reception', 'is_owner' => false],
            ['username' => 'content', 'name' => 'پریسا اکبری (محتوا)', 'mobile' => '09120000006', 'password' => 'Content@2026', 'role' => 'content', 'is_owner' => false],
        ];

        foreach ($staffAccounts as $acc) {
            $member = Staff::firstOrCreate(
                ['username' => $acc['username']],
                [
                    'name' => $acc['name'],
                    'mobile' => $acc['mobile'],
                    'password' => Hash::make($acc['password']),
                    'is_owner' => $acc['is_owner'],
                    'must_change_password' => false,
                    'is_active' => true,
                ]
            );
            $member->syncRoles([$acc['role']]);
        }
    }
}
