<?php

namespace Tests\Feature;

use App\Http\Middleware\ModerateChatMessage;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\RealEstateUser;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RequestedFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): RealEstateUser
    {
        return RealEstateUser::forceCreate(['email' => fake()->unique()->safeEmail(), 'role' => $role, 'password' => 'password']);
    }

    public function test_owner_registration_requires_id_and_admin_reviews_it(): void
    {
        Storage::fake('local');
        $data = ['role' => 'agent', 'first_name' => 'Test', 'last_name' => 'Owner', 'email' => 'owner@example.test', 'phone' => '+962700000011', 'password' => 'password', 'password_confirmation' => 'password', 'terms' => '1'];
        $this->post(route('auth.register.store'), $data)->assertSessionHasErrors('id_document');
        $this->post(route('auth.register.store'), $data + ['id_document' => UploadedFile::fake()->createWithContent('id.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/aAAAAABJRU5ErkJggg=='))])->assertRedirect(route('owner.dashboard'));
        $owner = RealEstateUser::where('email', $data['email'])->firstOrFail();
        $this->assertSame('pending', $owner->agentProfile->verification_status);
        $this->get(route('owner.property-form'))->assertRedirect(route('owner.account'));
        $this->post(route('properties.store'), [])->assertRedirect(route('owner.account'));
        $this->get(route('admin.users.identity', $owner))->assertForbidden();
        $admin = $this->user('admin');
        $this->withoutVite()->actingAs($admin)->get(route('admin.verifications'))->assertOk()->assertSee('Verify owner')->assertSee($owner->email);
        $this->actingAs($admin)->get(route('admin.users.identity', $owner))->assertOk();
        $this->patch(route('admin.users.verify', $owner), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('verified', $owner->agentProfile()->first()->verification_status);
        $this->actingAs($owner)->get(route('owner.property-form'))->assertOk();
        Property::forceCreate(['agent_id' => $owner->id, 'title' => 'Pending property', 'description' => 'Home', 'category' => 'apartment', 'area_sqm' => 100, 'city' => 'Amman', 'address' => 'Test', 'ownership_deed_url' => 'test.pdf', 'verification_status' => 'pending']);
        $this->get(route('owner.property-form'))->assertOk();
        $this->actingAs($owner)->put(route('owner.account.update'), [
            'email' => $owner->email, 'first_name' => 'Test', 'last_name' => 'Owner', 'phone' => '+962700000011',
            'id_document' => UploadedFile::fake()->createWithContent('new.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/aAAAAABJRU5ErkJggg==')),
        ])->assertRedirect();
        $this->assertSame('pending', $owner->agentProfile()->first()->verification_status);
    }

    public function test_hiding_chat_does_not_remove_it_for_the_other_participant(): void
    {
        $this->withoutMiddleware(ModerateChatMessage::class);
        $tenant = $this->user('tenant');
        $owner = $this->user('agent');
        $other = $this->user('tenant');
        $conversation = Conversation::unguarded(fn () => Conversation::create(['tenant_id' => $tenant->id, 'agent_id' => $owner->id]));
        $this->actingAs($other)->delete(route('conversations.hide', $conversation))->assertForbidden();
        $this->actingAs($tenant)->delete(route('conversations.hide', $conversation))->assertRedirect(route('seeker.chat'));
        $this->assertFalse($tenant->inboxConversations()->whereKey($conversation->id)->exists());
        $this->assertTrue($owner->inboxConversations()->whereKey($conversation->id)->exists());
        $this->assertDatabaseHas('conversations', ['id' => $conversation->id]);
        $this->actingAs($owner)->postJson(route('conversations.messages.store', $conversation), ['body' => 'Hello again'])->assertCreated();
        $this->assertTrue($tenant->inboxConversations()->whereKey($conversation->id)->exists());
    }

    public function test_only_admin_can_reject_a_pending_owner_and_rejected_owner_cannot_add_property(): void
    {
        Storage::fake('local')->put('verifications/identity/owner.png', 'test');
        $owner = $this->user('agent');
        $owner->agentProfile()->create(['first_name' => 'Test', 'last_name' => 'Owner', 'phone' => '+962700000051', 'id_document_url' => 'verifications/identity/owner.png'])->forceFill(['verification_status' => 'pending'])->save();
        $this->actingAs($owner)->patch(route('admin.users.verify', $owner), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->user('admin'))->patch(route('admin.users.verify', $owner), ['decision' => 'reject'])->assertRedirect();
        $this->assertSame('rejected', $owner->agentProfile()->value('verification_status'));
        $this->actingAs($owner)->post(route('properties.store'), [])->assertRedirect(route('owner.account'));
        $this->assertDatabaseCount('properties', 0);
    }

    public function test_a_user_can_submit_only_one_review_per_property(): void
    {
        $tenant = $this->user('tenant');
        $owner = $this->user('agent');
        $property = Property::forceCreate(['agent_id' => $owner->id, 'title' => 'Test', 'description' => 'Home', 'category' => 'apartment', 'area_sqm' => 100, 'city' => 'Amman', 'address' => 'Test', 'ownership_deed_url' => 'test.pdf']);
        $this->actingAs($tenant)->post(route('seeker.reviews.store', $property), ['rating' => 4, 'comment' => 'Nice'])->assertRedirect();
        $this->post(route('seeker.reviews.store', $property), ['rating' => 2, 'comment' => 'Again'])->assertSessionHas('reviewError');
        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_property_commission_can_only_be_changed_by_admin(): void
    {
        $owner = $this->user('agent');
        $property = Property::forceCreate(['agent_id' => $owner->id, 'title' => 'First', 'description' => 'Home', 'category' => 'apartment', 'area_sqm' => 100, 'city' => 'Amman', 'address' => 'Test', 'ownership_deed_url' => 'test.pdf']);
        $other = Property::forceCreate(['agent_id' => $owner->id, 'title' => 'Second', 'description' => 'Home', 'category' => 'apartment', 'area_sqm' => 100, 'city' => 'Amman', 'address' => 'Test', 'ownership_deed_url' => 'test.pdf']);
        $url = route('admin.commissions.properties.update', $property);
        $this->actingAs($this->user('tenant'))->put($url, ['percentage' => 7])->assertForbidden();
        $this->actingAs($this->user('admin'))->put($url, ['percentage' => 101])->assertSessionHasErrors('percentage');
        $this->withoutVite()->get(route('admin.commissions', ['owner' => $owner->id]))->assertOk()->assertSee('First')->assertSee('Second')->assertDontSee('Commission rates by property type');
        $this->put($url, ['percentage' => 7])->assertRedirect();
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'approved_commission_rate' => 7]);
        $this->assertNull($other->fresh()->approved_commission_rate);
        $otherOwner = $this->user('agent');
        $anotherProperty = Property::forceCreate(['agent_id' => $otherOwner->id, 'title' => 'Other owner', 'description' => 'Home', 'category' => 'apartment', 'area_sqm' => 100, 'city' => 'Amman', 'address' => 'Test', 'ownership_deed_url' => 'test.pdf']);
        $this->put(route('admin.commissions.properties.update', $anotherProperty), ['percentage' => 12])->assertRedirect();
        $this->assertEquals(7, $property->fresh()->approved_commission_rate);
        $this->assertEquals(12, $anotherProperty->fresh()->approved_commission_rate);
    }

    public function test_admin_can_search_owners_and_only_see_selected_owners_properties(): void
    {
        $this->withoutVite();
        $owner = $this->user('agent');
        $owner->agentProfile()->create(['first_name' => 'Rana', 'last_name' => 'Saleh', 'agency_name' => 'Green Homes', 'phone' => '+962700000077']);
        $other = $this->user('agent');
        $other->agentProfile()->create(['first_name' => 'Hadi', 'last_name' => 'Nasser', 'phone' => '+962700000078']);
        $data = ['description' => 'Home', 'category' => 'apartment', 'area_sqm' => 100, 'city' => 'Amman', 'address' => 'Test', 'ownership_deed_url' => 'test.pdf'];
        Property::forceCreate(['agent_id' => $owner->id, 'title' => 'Rana listing'] + $data);
        Property::forceCreate(['agent_id' => $other->id, 'title' => 'Hadi listing'] + $data);
        $url = route('admin.commissions');
        $this->get($url)->assertRedirect(route('auth.login'));
        $this->actingAs($this->user('tenant'))->get($url)->assertForbidden();
        $this->actingAs($this->user('admin'))->get($url)->assertOk()->assertSee('Rana')->assertSee('Hadi')->assertDontSee('Rana listing');
        $this->get(route('admin.commissions', ['q' => 'Rana Saleh']))->assertOk()->assertSee('Rana')->assertDontSee('Hadi');
        $this->get(route('admin.commissions', ['q' => 'Green Homes']))->assertOk()->assertSee('Rana')->assertDontSee('Hadi');
        $this->get(route('admin.commissions', ['q' => $owner->email]))->assertOk()->assertSee('Rana')->assertDontSee('Hadi');
        $this->get(route('admin.commissions', ['q' => 'not-a-real-owner']))->assertOk()->assertSee('No owners match your search.');
        $this->get(route('admin.commissions', ['owner' => $owner->id]))->assertOk()->assertSee('Rana listing')->assertDontSee('Hadi listing');
        $selectedUrl = route('admin.commissions', ['q' => 'Rana', 'owner' => $owner->id]);
        $property = $owner->properties()->firstOrFail();
        $this->from($selectedUrl)->put(route('admin.commissions.properties.update', $property), ['percentage' => 8])->assertRedirect($selectedUrl);
        $this->get($selectedUrl)->assertOk()->assertSee('value="8"', false)->assertDontSee('Hadi listing');
        $empty = $this->user('agent');
        $this->get(route('admin.commissions', ['owner' => $empty->id]))->assertOk()->assertSee('This owner has no properties yet.');
        $this->get(route('admin.commissions', ['owner' => $this->user('tenant')->id]))->assertNotFound();
    }

    public function test_commission_inputs_suggest_category_defaults_without_overwriting_saved_rates(): void
    {
        $this->withoutVite();
        $owner = $this->user('agent');
        $data = ['agent_id' => $owner->id, 'description' => 'Home', 'area_sqm' => 100, 'city' => 'Amman', 'address' => 'Test', 'ownership_deed_url' => 'test.pdf'];
        $studio = Property::forceCreate(['title' => 'Studio', 'category' => 'studio'] + $data);
        $apartment = Property::forceCreate(['title' => 'Apartment', 'category' => 'apartment'] + $data);
        $free = Property::forceCreate(['title' => 'Free', 'category' => 'studio', 'approved_commission_rate' => 0] + $data);
        DB::table('category_commission_rates')->insert(['category' => 'apartment', 'percentage' => 8]);

        $response = $this->actingAs($this->user('admin'))->get(route('admin.commissions', ['owner' => $owner->id]));
        $response->assertOk()->assertSee('id="rate-'.$studio->id.'" name="percentage" type="number" min="0" max="100" step="0.01" value="3"', false)
            ->assertSee('id="rate-'.$apartment->id.'" name="percentage" type="number" min="0" max="100" step="0.01" value="8"', false)
            ->assertSee('id="rate-'.$free->id.'" name="percentage" type="number" min="0" max="100" step="0.01" value="0"', false)
            ->assertSee('Suggested rate based on property type. Save to apply it.');
        $this->assertNull($studio->fresh()->approved_commission_rate);
        $this->assertNull($apartment->fresh()->approved_commission_rate);
    }

    public function test_demo_seeder_is_repeatable_and_marks_generated_reviews(): void
    {
        $owner = $this->user('agent');
        $owner->update(['email' => 'makan-demo-agent-76198e8019@example.com']);
        $owner->agentProfile()->create(['first_name' => 'Demo', 'last_name' => 'Owner', 'phone' => '+962700000021']);
        $property = Property::forceCreate(['agent_id' => $owner->id, 'title' => 'Test', 'description' => 'Home', 'category' => 'apartment', 'area_sqm' => 100, 'city' => 'Amman', 'address' => 'Test', 'ownership_deed_url' => 'test.pdf']);
        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->assertSame('verified', $owner->agentProfile()->first()->verification_status);
        $this->assertSame(3, $property->reviews()->where('is_demo', true)->count());
        $this->withoutVite()->actingAs($this->user('tenant'))->get(route('seeker.reviews.index', $property))
            ->assertOk()->assertSee('Lina')->assertSee('Haddad')->assertSee('Sample review')->assertDontSee('Sample Reviewer 1');
    }
}
