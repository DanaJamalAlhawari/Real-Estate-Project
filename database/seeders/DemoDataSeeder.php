<?php

namespace Database\Seeders;

use App\Models\Property;
use App\Models\RealEstateUser;
use App\Models\Review;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo reviews may only be seeded in local or testing environments.');
        }

        $demoAgent = RealEstateUser::where('email', 'makan-demo-agent-76198e8019@example.com')->where('role', 'agent')->first();
        $demoAgent?->agentProfile?->forceFill(['verification_status' => 'verified'])->save();

        $examples = [
            ['The listing was clear and the location was convenient for getting around.', 4],
            ['The space was comfortable and matched the photos. Communication was straightforward.', 5],
            ['A practical place with useful amenities; a little street noise during busy hours.', 4],
            ['The owner answered questions quickly, and the space was clean on arrival.', 5],
            ['The location worked well for daily errands, though parking took some patience.', 3],
            ['A tidy place with good natural light. The check-in process was simple.', 4],
            ['Convenient for a short stay and generally quiet in the evening.', 4],
            ['The description was helpful, although some furnishings felt a little dated.', 3],
            ['Good communication and a comfortable layout for my needs.', 5],
        ];
        $names = [['Lina', 'Haddad'], ['Omar', 'Saleh'], ['Maya', 'Khoury']];
        foreach (range(0, 2) as $index) {
            $email = 'makan-sample-reviewer-'.($index + 1).'@example.invalid';
            $reviewer = RealEstateUser::firstOrCreate(['email' => $email], ['role' => 'tenant', 'password' => Str::random(64)]);
            if ($reviewer->role !== 'tenant') {
                throw new \RuntimeException('Sample reviewer email is already used by another account.');
            }
            $name = $names[$index];
            $profile = $reviewer->tenantProfile;
            $isOriginalSample = $profile?->first_name === 'Sample' && $profile?->last_name === 'Reviewer '.($index + 1);
            $isNamedSample = $profile?->first_name === $name[0] && $profile?->last_name === $name[1];
            if (! $reviewer->wasRecentlyCreated && ! $isOriginalSample && ! $isNamedSample) {
                throw new \RuntimeException('Sample reviewer email is already used by another account.');
            }
            $reviewer->tenantProfile()->firstOrCreate([], [
                'first_name' => $name[0], 'last_name' => $name[1], 'phone' => '+96270000000'.($index + 1),
            ]);
            Property::query()->select('id')->each(function ($property) use ($reviewer, $examples, $index) {
                [$comment, $rating] = $examples[abs(crc32($property->id.'-'.$index)) % count($examples)];
                $review = Review::unguarded(fn () => Review::firstOrCreate(
                    ['property_id' => $property->id, 'tenant_id' => $reviewer->id],
                    ['rating' => $rating, 'comment' => $comment, 'is_demo' => true]
                ));
                if ($review->is_demo) {
                    $review->forceFill(['rating' => $rating, 'comment' => $comment])->save();
                }
            });
        }
        $this->call(SampleReviewerNamesSeeder::class);
    }
}
