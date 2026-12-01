<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
try {
    $schema = $argv[1] ?? '';
    $accountsFile = $argv[2] ?? '';
    if (! $accountsFile || file_exists($accountsFile) || ! is_dir(dirname($accountsFile))
        || str_starts_with(strtolower(realpath(dirname($accountsFile)).DIRECTORY_SEPARATOR), strtolower(realpath(base_path('..')).DIRECTORY_SEPARATOR))) {
        fwrite(STDERR, "Supply a new credential output file outside the checkout.\n");
        exit(1);
    }

    $connection = DB::connection('mysql');
    $config = $connection->getConfig();
    if (! app()->environment('local') || config('database.default') !== 'mysql' || ! in_array($config['host'], ['localhost', '127.0.0.1'], true) || $config['database'] !== 'intelliride_rental' || ! preg_match('/^intelliride_qa_[a-f0-9]{12}$/D', $schema)) {
        throw new RuntimeException('Refusing to set up QA on this database.');
    }
    $connection->getPdo()->exec("CREATE DATABASE $schema CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    config(['database.connections.mysql.database' => $schema, 'database.connections.mysql.url' => null]);
    DB::purge('mysql');
    if ($kernel->call('migrate', ['--force' => true, '--seed' => true]) !== 0) {
        throw new RuntimeException('Isolated MySQL migration or seed failed.');
    }
    $branch = DB::table('branch_tb')->value('ID');
    $role = DB::table('roles_tb')->orderBy('ID')->value('ID');
    $dept = DB::table('department_tb')->orderBy('ID')->value('ID');
    $des = DB::table('designation_tb')->orderBy('ID')->value('ID');
    $qa = [];
    $owner = null;
    DB::transaction(function () use ($branch, $role, $dept, $des, &$qa, &$owner) {
        foreach (['Admin' => 'super_admin', 'Staff' => 'user', 'Observer' => 'user'] as $name => $type) {
            $email = strtolower($name).'@intelliride-qa.example.test';
            $password = bin2hex(random_bytes(18)).'Z!';
            $emp = DB::table('staff_tb')->insertGetId(['branch_id' => $branch, 'designation_id' => $des, 'department_id' => $dept, 'emp_code' => 'QA-'.$name, 'first_name' => 'QA', 'last_name' => $name, 'phone' => '0000000000', 'status' => true], 'ID');
            $id = DB::table('users_tb')->insertGetId(['role_id' => $role, 'branch_id' => $branch, 'username' => 'QA '.$name, 'email' => $email, 'password' => Hash::make($password), 'user_type' => $type, 'managed_by_user_id' => $owner, 'emp_id' => (string) $emp, 'status' => true], 'ID');
            DB::table('staff_tb')->where('ID', $emp)->update(['user_id' => $id]);
            $qa[$name] = ['email' => $email, 'password' => $password];
            if ($type === 'super_admin') {
                $owner = $id;
            }
            if ($name === 'Staff') {
                DB::table('user_permission_tb')->insert(['user_id' => $id, 'permission_code' => 'dashboard.view', 'effect' => 'allow']);
            }
        }
        DB::table('authorization_state_tb')->where('ID', 1)->update(['enabled' => true]);
        $category = DB::table('vehicle_category_tb')->value('ID');
        $fuel = DB::table('fuel_type_tb')->value('ID');
        $transmission = DB::table('transmission_type_tb')->value('ID');
        $brand = DB::table('vehicle_brand_tb')->insertGetId(['brand_name' => 'QA Brand'], 'ID');
        $model = DB::table('vehicle_model_tb')->insertGetId(['brand_id' => $brand, 'fuel_type_id' => $fuel, 'transmission_type_id' => $transmission, 'model_name' => 'QA Model'], 'ID');
        $vehicle = DB::table('vehicle_tb')->insertGetId(['branch_id' => $branch, 'category_id' => $category, 'brand_id' => $brand, 'model_id' => $model, 'fuel_type_id' => $fuel, 'transmission_type_id' => $transmission, 'vehicle_number' => 'QA-001', 'mileage' => 1000, 'status' => 'Available'], 'ID');
        DB::table('rental_package_tb')->insert(['vehicle_id' => $vehicle, 'package_name' => 'QA Daily', 'billing_unit' => 'day', 'rate_per_unit' => '8000.00', 'included_km_per_unit' => 100, 'extra_km_charge' => '75.00', 'security_deposit' => '0.00', 'minimum_units' => 1, 'status' => true]);
    });
    if (file_put_contents($accountsFile, json_encode($qa, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        throw new RuntimeException('Could not write the synthetic browser account file.');
    }
    echo "Isolated MySQL QA schema migrated and seeded.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Isolated fixture provisioning failed ('.$error::class."). Check the loopback connection, fresh schema name and credential-file path.\n");
    exit(1);
}
