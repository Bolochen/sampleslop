<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Create demo company
        $company = Company::create([
            'name'               => 'Demo Company',
            'email'              => 'demo@company.com',
            'phone'              => '021-12345678',
            'address'            => 'Jakarta, Indonesia',
            'currency'           => 'IDR',
            'fiscal_year_start'  => 1,
        ]);

        // Create admin user
        User::create([
            'company_id' => $company->id,
            'name'       => 'Admin',
            'email'      => 'admin@demo.com',
            'password'   => Hash::make('password'),
            'role'       => 'admin',
        ]);

        // Seed Chart of Accounts for this company
        (new AccountSeeder())->run($company);

        $this->command->info('Demo company seeded with Chart of Accounts.');
        $this->command->info('Login: admin@demo.com / password');
    }
}
