<?php

namespace Database\Seeders;

use App\Models\RealEstateUser;
use Illuminate\Database\Seeder;

class SampleReviewerNamesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Sample reviewers may only be updated locally or in tests.');
        }

        $names = [['Lina', 'Haddad'], ['Omar', 'Saleh'], ['Maya', 'Khoury']];
        foreach ($names as $index => [$firstName, $lastName]) {
            $user = RealEstateUser::where('email', 'makan-sample-reviewer-'.($index + 1).'@example.invalid')->where('role', 'tenant')->first();
            $profile = $user?->tenantProfile;
            if ($profile && $profile->first_name === 'Sample' && $profile->last_name === 'Reviewer '.($index + 1)) {
                $profile->update(['first_name' => $firstName, 'last_name' => $lastName]);
            }
        }
    }
}
