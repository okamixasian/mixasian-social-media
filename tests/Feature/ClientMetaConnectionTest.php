<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Client;
use App\Models\ClientMetaConnection;
use App\Models\User;
use App\Services\ClientMetaSession;
use App\Services\MetaGraph;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as MetaRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ClientMetaConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'inertia.ssr.enabled' => false,
            'services.meta.app_id' => '12345',
            'services.meta.app_secret' => 'test-app-secret',
            'services.meta.config_id' => '54321',
            'services.meta.redirect_uri' => 'https://mixasian.example/meta/callback',
            'services.meta.graph_version' => 'v27.0',
        ]);

        Http::preventStrayRequests();
    }

    public function test_the_removed_meta_photo_publication_endpoint_is_unavailable_to_an_admin(): void
    {
        $client = Client::factory()->create();
        $this->signInAsAdmin();
        $url = route('clients.meta.show', $client).'/photos';

        $this->get($url)->assertNotFound();
        $this->post($url)->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_the_old_meta_url_redirects_to_the_management_tab(): void
    {
        $client = Client::factory()->create();
        $this->signInAsAdmin();

        $this->get(route('clients.meta.show', $client))
            ->assertRedirect($this->managementUrl($client));

        Http::assertNothingSent();
    }

    #[TestWith(['pages_manage_posts', 12345678910])]
    #[TestWith(['instagram_content_publish', '98765432101'])]
    public function test_add_account_connects_only_the_pair_identified_by_an_asset_grant(string $scope, int|string $target): void
    {
        $this->signInAsAdmin();
        $this->fakeAuthorization(additionalPages: [$this->partnerPage()], granularScopes: [
            ['scope' => $scope, 'target_ids' => [$target]],
        ]);
        Http::fake([
            '*/debug_token*' => Http::response(['data' => ['app_id' => '12345', 'is_valid' => true]]),
            '*/12345678910?*' => Http::response(),
        ]);

        $state = $this->startFlow();
        $originalFlow = session()->get(ClientMetaSession::KEY);
        $callback = route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']);
        $selectionUrl = route('clients.meta.add.show');
        $this->get($callback)->assertRedirect($selectionUrl);
        $this->assertDatabaseCount('clients', 0);
        $this->get($selectionUrl)->assertInertia(fn (Assert $page) => $page
            ->component('clients/connect-meta')
            ->has('choices', 1)
            ->where('choices.0.facebook_page_id', '12345678910'));

        $response = $this->post(route('clients.meta.add.store'), ['page_id' => '12345678910']);
        $client = Client::query()->sole();
        $response->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'detail']));
        $this->assertSame('Mixasian Studio', $client->name);
        $this->assertTrue($client->is_active);
        $this->assertSame('98765432101', $client->metaConnection()->sole()->instagram_account_id);
        Http::assertSent(fn (MetaRequest $request) => str_contains($request->url(), '/debug_token')
            && str_contains($request->url(), 'input_token=synthetic-long-user-token'));
        Http::assertNotSent(fn (MetaRequest $request) => str_contains($request->url(), 'input_token=partner-page-token'));
        $this->get($this->managementUrl($client))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tab', 'meta')
                ->where('metaManagement.connection.facebook_page_name', 'Mixasian Studio')
                ->where('metaManagement.connection.instagram_username', 'mixasian.studio')
                ->where('metaManagement.connection.needs_reconnect', false));

        $this->get($callback)->assertRedirect(route('home'));
        $this->withSession([ClientMetaSession::KEY => $originalFlow])
            ->get($callback)->assertRedirect(route('home'));
        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseCount('client_meta_connections', 1);
    }

    public function test_add_account_requires_a_selection_when_multiple_pairs_are_eligible(): void
    {
        $this->signInAsAdmin();
        $this->fakeAuthorization(additionalPages: [$this->partnerPage()], granularScopes: [
            ['scope' => 'pages_read_engagement', 'target_ids' => ['12345678910', '24681012']],
            ['scope' => 'instagram_basic', 'target_ids' => ['98765432101', '10111213']],
        ]);
        Http::fake(['*/debug_token*' => Http::response(['data' => ['app_id' => '12345', 'is_valid' => true]])]);

        $state = $this->startFlow();
        $selectionUrl = route('clients.meta.add.show');
        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect($selectionUrl);
        $this->assertDatabaseCount('clients', 0);
        $this->assertDatabaseCount('client_meta_connections', 0);
        $this->assertNoPageTokenCheck();

        $this->get($selectionUrl)->assertInertia(fn (Assert $page) => $page
            ->component('clients/connect-meta')
            ->has('choices', 2)
            ->has('choices.0', 6)
            ->has('choices.1', 6)
            ->where('choices.0.facebook_page_name', 'Mixasian Studio')
            ->where('choices.0.facebook_profile_picture_url', 'https://scontent.xx.fbcdn.net/authorized-facebook.jpg')
            ->where('choices.0.instagram_profile_picture_url', 'https://scontent.xx.fbcdn.net/authorized-instagram.jpg')
            ->where('choices.1.facebook_page_name', 'Partner Studio')
            ->where('choices.1.instagram_username', 'partner.studio')
            ->where('choices.1.facebook_profile_picture_url', null)
            ->where('choices.1.instagram_profile_picture_url', 'https://scontent.xx.fbcdn.net/partner-ig.jpg?oe=test-signature')
            ->missing('choices.1.access_token')
            ->missing('choices.1.instagram_user_access_token'))
            ->assertDontSee('partner-page-token');

        $storeUrl = route('clients.meta.add.store');
        $this->from($selectionUrl)->post($storeUrl, ['page_id' => '999999'])
            ->assertRedirect($selectionUrl)->assertSessionHasErrors('page_id');
        $this->assertNoPageTokenCheck();

        $oldSelection = session()->get(ClientMetaSession::KEY);
        $response = $this->post($storeUrl, ['page_id' => '24681012']);
        $client = Client::query()->sole();
        $response->assertRedirect(route('clients.show', ['client' => $client, 'tab' => 'detail']));
        $this->assertSame('Partner Studio', $client->name);
        $this->assertTrue($client->is_active);
        $this->assertSame('partner.studio', $client->metaConnection()->sole()->instagram_username);
        Http::assertSent(fn (MetaRequest $request) => str_contains($request->url(), '/debug_token')
            && str_contains($request->url(), 'input_token=partner-page-token'));

        $this->withSession([ClientMetaSession::KEY => $oldSelection])
            ->post($storeUrl, ['page_id' => '12345678910'])->assertRedirect(route('home'));
        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseCount('client_meta_connections', 1);
    }

    #[TestWith([[]])]
    #[TestWith([[['scope' => 'pages_manage_posts'], ['scope' => 'instagram_basic'], ['scope' => 'business_management', 'target_ids' => ['77777']]]])]
    #[TestWith([[['scope' => 'pages_manage_posts', 'target_ids' => ['12345678910', '24681012']]]])]
    public function test_add_account_requires_confirmation_if_meta_does_not_identify_a_specific_asset(array $scopes): void
    {
        $this->signInAsAdmin();
        $this->fakeAuthorization(granularScopes: $scopes);

        $selectionUrl = route('clients.meta.add.show');
        $this->get(route('clients.meta.callback', ['state' => $this->startFlow(), 'code' => 'test-code']))
            ->assertRedirect($selectionUrl);
        $this->get($selectionUrl)->assertInertia(fn (Assert $page) => $page
            ->has('choices', 1)
            ->where('choices.0.facebook_page_id', '12345678910'));

        $this->assertDatabaseCount('clients', 0);
        $this->assertDatabaseCount('client_meta_connections', 0);
        $this->assertNoPageTokenCheck();
    }

    #[TestWith([[['scope' => 'pages_show_list', 'target_ids' => ['12345678910']], ['scope' => 'instagram_basic', 'target_ids' => ['10111213']]]])]
    #[TestWith([[['scope' => 'pages_manage_posts', 'target_ids' => []]]])]
    public function test_add_account_requests_reconnect_if_no_pair_matches_the_asset_grants(array $scopes): void
    {
        $this->signInAsAdmin();
        $this->fakeAuthorization(additionalPages: [$this->partnerPage()], granularScopes: $scopes);

        $this->get(route('clients.meta.callback', ['state' => $this->startFlow(), 'code' => 'test-code']))
            ->assertRedirect(route('home'))
            ->assertInertiaFlash('toast.message', 'No eligible account pair matches the assets selected in Facebook. Review your Facebook selections and reconnect.');

        $this->assertDatabaseCount('clients', 0);
        $this->assertDatabaseCount('client_meta_connections', 0);
        $this->assertNoPageTokenCheck();
    }

    public function test_unusable_photo_urls_do_not_expose_credentials_or_block_a_meta_choice(): void
    {
        $client = Client::factory()->create();
        $this->signInAsAdmin();
        $this->fakeAuthorization(includeEligiblePage: false, additionalPages: [[
            'id' => '24681012',
            'name' => 'Partner Studio',
            'tasks' => ['CREATE_CONTENT'],
            'access_token' => 'partner-page-token',
            'picture' => ['data' => ['url' => 'http://scontent.xx.fbcdn.net/partner.jpg']],
            'instagram_business_account' => [
                'id' => '10111213',
                'username' => 'partner.studio',
                'profile_picture_url' => 'https://scontent.xx.fbcdn.net/partner-ig.jpg?ACCESS_TOKEN=private-test-value',
            ],
        ]]);
        Http::fake(['*/debug_token*' => Http::response(['data' => ['app_id' => '12345', 'is_valid' => true]])]);

        $this->get(route('clients.meta.callback', ['state' => $this->startFlow($client), 'code' => 'test-code']))
            ->assertRedirect($this->managementUrl($client));
        $this->get($this->managementUrl($client))->assertInertia(fn (Assert $page) => $page
            ->has('metaManagement.choices', 1)
            ->where('metaManagement.choices.0.facebook_profile_picture_url', null)
            ->where('metaManagement.choices.0.instagram_profile_picture_url', null))
            ->assertDontSee('private-test-value');

        $this->post(route('clients.meta.store', $client), ['page_id' => '24681012'])
            ->assertRedirect($this->managementUrl($client));
        $this->assertSame('partner.studio', $client->metaConnection()->sole()->instagram_username);
    }

    public function test_add_account_reports_cancellation_without_creating_a_client(): void
    {
        $this->signInAsAdmin();
        $state = $this->startFlow();

        $this->get(route('clients.meta.callback', ['state' => $state, 'error' => 'access_denied']))
            ->assertRedirect(route('home'))
            ->assertInertiaFlash('toast.message', 'Meta authorization was cancelled. Start the connection again.');

        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect(route('home'));

        Http::assertNothingSent();
        $this->assertDatabaseCount('clients', 0);
        $this->assertDatabaseCount('client_meta_connections', 0);
    }

    public function test_add_account_reports_when_there_are_no_eligible_pages(): void
    {
        $this->signInAsAdmin();
        $this->fakeAuthorization(includeEligiblePage: false);
        $this->get(route('clients.meta.callback', ['state' => $this->startFlow(), 'code' => 'empty']))
            ->assertRedirect(route('home'))
            ->assertInertiaFlash('toast.message', 'No eligible Facebook Page was found. Check that it is linked to Instagram Business and that you have permission to create content.');
        $this->assertDatabaseCount('clients', 0);
        $this->assertNoPageTokenCheck();
    }

    public function test_add_account_does_not_create_any_records_when_token_verification_fails(): void
    {
        $this->signInAsAdmin();
        $this->fakeAuthorization(granularScopes: [
            ['scope' => 'pages_show_list', 'target_ids' => ['12345678910']],
        ]);
        Http::fake(['*/debug_token*' => Http::response(['data' => ['app_id' => '99999', 'is_valid' => true]])]);

        $this->get(route('clients.meta.callback', ['state' => $this->startFlow(), 'code' => 'invalid-token']))
            ->assertRedirect(route('clients.meta.add.show'));
        $this->post(route('clients.meta.add.store'), ['page_id' => '12345678910'])
            ->assertRedirect(route('home'))
            ->assertInertiaFlash('toast.message', 'Meta did not verify the Page token. Start the connection again.');

        $this->assertDatabaseCount('clients', 0);
        $this->assertDatabaseCount('client_meta_connections', 0);
    }

    public function test_add_account_rolls_back_the_client_if_the_connection_cannot_be_saved(): void
    {
        $this->signInAsAdmin();
        $this->fakeAuthorization(granularScopes: [
            ['scope' => 'pages_show_list', 'target_ids' => ['12345678910']],
        ]);
        Http::fake(['*/debug_token*' => Http::response(['data' => ['app_id' => '12345', 'is_valid' => true]])]);
        ClientMetaConnection::creating(function (): never {
            throw new \RuntimeException('Simulated database write failure.');
        });

        $state = $this->startFlow();
        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect(route('clients.meta.add.show'));
        $this->post(route('clients.meta.add.store'), ['page_id' => '12345678910'])
            ->assertServerError();

        $this->assertDatabaseCount('clients', 0);
        $this->assertDatabaseCount('client_meta_connections', 0);
    }

    public function test_add_account_callback_is_bound_to_the_user_who_started_it(): void
    {
        $this->signInAsAdmin();
        $state = $this->startFlow();
        $this->signInAsAdmin();

        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect(route('home'))
            ->assertInertiaFlash('toast.type', 'error');

        Http::assertNothingSent();
        $this->assertDatabaseCount('clients', 0);
    }

    public function test_an_admin_can_authorize_select_and_store_a_page_and_its_linked_instagram_account(): void
    {
        $client = Client::factory()->create(['name' => 'Custom client name', 'is_active' => false]);
        $this->signInAsAdmin();
        $this->fakeAuthorization(additionalPages: [$this->partnerPage()], granularScopes: [
            ['scope' => 'instagram_basic', 'target_ids' => ['98765432101']],
        ]);
        Http::fake([
            '*/debug_token*' => Http::response(['data' => [
                'app_id' => '12345',
                'is_valid' => true,
                'expires_at' => 0,
                'data_access_expires_at' => now()->addDays(30)->timestamp,
            ]]),
            '*/12345678910?*' => Http::response(),
        ]);

        $state = $this->startFlow($client);

        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect($this->managementUrl($client));

        $this->get($this->managementUrl($client))
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/show')
                ->where('tab', 'meta')
                ->where('client.id', $client->id)
                ->where('metaManagement.configured', true)
                ->where('metaManagement.connection', null)
                ->has('metaManagement.choices', 1)
                ->where('metaManagement.choices.0.facebook_page_id', '12345678910')
                ->where('metaManagement.choices.0.instagram_username', 'mixasian.studio')
                ->where('metaManagement.choices.0.facebook_profile_picture_url', 'https://scontent.xx.fbcdn.net/authorized-facebook.jpg')
                ->where('metaManagement.choices.0.instagram_profile_picture_url', 'https://scontent.xx.fbcdn.net/authorized-instagram.jpg')
                ->missing('metaManagement.choices.0.access_token')
                ->missing('metaManagement.choices.0.instagram_user_access_token'))
            ->assertDontSee('synthetic-page-token')
            ->assertDontSee('synthetic-long-user-token');

        $this->from($this->managementUrl($client))
            ->post(route('clients.meta.store', $client), ['page_id' => '24681012'])
            ->assertRedirect($this->managementUrl($client))
            ->assertSessionHasErrors('page_id');
        $this->assertNoPageTokenCheck();

        $this->post(route('clients.meta.store', $client), ['page_id' => '12345678910'])
            ->assertRedirect($this->managementUrl($client));

        $connection = $client->metaConnection()->sole();
        $this->assertSame('Custom client name', $client->fresh()->name);
        $this->assertFalse($client->fresh()->is_active);
        $this->assertSame('synthetic-page-token', $connection->access_token);
        $this->assertNotSame('synthetic-page-token', $connection->getRawOriginal('access_token'));
        $this->assertArrayNotHasKey('access_token', $connection->toArray());
        $this->assertSame('synthetic-long-user-token', $connection->instagram_user_access_token);
        $this->assertNotSame('synthetic-long-user-token', $connection->getRawOriginal('instagram_user_access_token'));
        $this->assertArrayNotHasKey('instagram_user_access_token', $connection->toArray());
        $this->assertSame('98765432101', $connection->instagram_account_id);
        $this->assertTrue($connection->expires_at->isFuture());

        $this->get($this->managementUrl($client))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metaManagement.connection.instagram_username', 'mixasian.studio')
                ->where('metaManagement.connection.needs_reconnect', false)
                ->where('sidebarClients.0.id', $client->id)
                ->missing('sidebarClients.0.meta_connection.access_token')
                ->missing('metaManagement.connection.access_token')
                ->has('metaManagement.choices', 0));

        Http::assertSent(fn (MetaRequest $request) => str_contains($request->url(), '/me/accounts?')
            && $request->hasHeader('Authorization', 'Bearer synthetic-long-user-token')
            && str_contains(urldecode($request->url()), 'picture.type(square),instagram_business_account{id,username,profile_picture_url}'));
        Http::assertSent(fn (MetaRequest $request) => str_contains($request->url(), '/oauth/access_token?')
            && str_contains($request->url(), 'fb_exchange_token=synthetic-short-user-token'));
    }

    public function test_profile_pictures_are_loaded_for_an_existing_connection_and_cached(): void
    {
        $client = Client::factory()->create();
        $this->connectedClient($client);
        $this->signInAsAdmin();

        Http::fake(['*/12345678910?*' => Http::response([
            'picture' => ['data' => ['url' => 'https://scontent.xx.fbcdn.net/page.jpg', 'is_silhouette' => false]],
            'instagram_business_account' => [
                'id' => '98765432101',
                'profile_picture_url' => 'https://scontent.xx.fbcdn.net/instagram.jpg',
            ],
        ])]);

        for ($request = 0; $request < 2; $request++) {
            $this->get($this->managementUrl($client))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('metaManagement.connection.facebook_profile_picture_url', 'https://scontent.xx.fbcdn.net/page.jpg')
                    ->where('metaManagement.connection.instagram_profile_picture_url', 'https://scontent.xx.fbcdn.net/instagram.jpg')
                    ->missing('metaManagement.connection.access_token'))
                ->assertDontSee('synthetic-page-token');
        }

        Http::assertSentCount(1);
        Http::assertSent(fn (MetaRequest $request) => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer synthetic-page-token'));
    }

    public function test_assigned_team_can_view_connection_summary_without_fetching_meta(): void
    {
        $client = Client::factory()->create();
        $this->connectedClient($client)->update(['instagram_user_access_token' => 'synthetic-instagram-token']);
        $unassigned = Client::factory()->create();
        $this->connectedClient($unassigned);
        $member = User::factory()->create(['role' => UserRole::Team]);
        $member->assignedClients()->attach($client);
        $this->actingAs($member);

        Http::fake();

        $this->get(route('clients.show', ['client' => $unassigned, 'tab' => 'detail']))->assertNotFound();

        foreach (['publish', 'content', 'detail'] as $tab) {
            $this->get(route('clients.show', ['client' => $client, 'tab' => $tab]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('tab', $tab)
                    ->where('canManage', false)
                    ->where('connection', [
                        'facebook_page_name' => 'Mixasian Studio',
                        'instagram_username' => 'mixasian.studio',
                        'needs_reconnect' => false,
                    ])
                    ->missing('metaAccount')
                    ->missing('publishAccountPictures')
                    ->where('metaManagement', null))
                ->assertDontSee('synthetic-page-token')
                ->assertDontSee('synthetic-instagram-token');
        }

        Http::assertNothingSent();
    }

    public function test_publishing_account_pictures_load_on_demand_for_an_assigned_client(): void
    {
        $client = Client::factory()->create();
        $this->connectedClient($client);
        $unassigned = Client::factory()->create();
        $this->connectedClient($unassigned);
        $member = User::factory()->create(['role' => UserRole::Team]);
        $member->assignedClients()->attach($client);
        $this->actingAs($member);

        Http::fake(['*/12345678910?*' => Http::response([
            'picture' => ['data' => ['url' => 'https://scontent.xx.fbcdn.net/page.jpg']],
            'instagram_business_account' => [
                'id' => '98765432101',
                'profile_picture_url' => 'https://scontent.xx.fbcdn.net/instagram.jpg',
            ],
        ])]);

        $page = $this->get(route('clients.show', $client))->viewData('page');
        $this->get(route('clients.show', $unassigned), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $page['version'],
            'X-Inertia-Partial-Component' => 'clients/show',
            'X-Inertia-Partial-Data' => 'publishAccountPictures',
        ])->assertNotFound();
        Http::assertNothingSent();

        $this->get(route('clients.show', ['client' => $client, 'tab' => 'detail']))
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('publishAccountPictures', fn (Assert $partial) => $partial
                    ->where('publishAccountPictures', null)));
        Http::assertNothingSent();

        foreach (['publish', 'content'] as $tab) {
            $this->get(route('clients.show', ['client' => $client, 'tab' => $tab]))
                ->assertInertia(fn (Assert $page) => $page
                    ->missing('publishAccountPictures')
                    ->reloadOnly('publishAccountPictures', fn (Assert $partial) => $partial
                        ->where('publishAccountPictures', [
                            'facebook_profile_picture_url' => 'https://scontent.xx.fbcdn.net/page.jpg',
                            'instagram_profile_picture_url' => 'https://scontent.xx.fbcdn.net/instagram.jpg',
                        ])));
        }

        Http::assertSentCount(1);
    }

    public function test_publishing_account_pictures_use_fallbacks_when_meta_is_unavailable(): void
    {
        $client = Client::factory()->create();
        $this->connectedClient($client);
        $this->signInAsAdmin();
        Http::fake(['*/12345678910?*' => Http::response([], 503)]);

        $this->get(route('clients.show', $client))
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('publishAccountPictures', fn (Assert $partial) => $partial
                    ->where('publishAccountPictures', [
                        'facebook_profile_picture_url' => null,
                        'instagram_profile_picture_url' => null,
                    ])));

        Http::assertSentCount(1);
    }

    public function test_profile_pictures_fall_back_during_meta_outages_and_retry_after_a_minute(): void
    {
        $client = Client::factory()->create();
        $this->connectedClient($client);
        $this->signInAsAdmin();

        Http::fake(['*/12345678910?*' => Http::sequence()
            ->push([], 503)
            ->push([
                'picture' => ['data' => ['url' => 'https://scontent.xx.fbcdn.net/page.jpg']],
                'instagram_business_account' => [
                    'id' => '1234',
                    'profile_picture_url' => 'https://scontent.xx.fbcdn.net/other-account.jpg',
                ],
            ])]);

        for ($request = 0; $request < 2; $request++) {
            $this->get($this->managementUrl($client))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('metaManagement.connection.facebook_profile_picture_url', null)
                    ->where('metaManagement.connection.instagram_profile_picture_url', null)
                    ->where('metaManagement.connection.needs_reconnect', false));
        }

        Http::assertSentCount(1);
        $this->travel(61)->seconds();

        $this->get($this->managementUrl($client))
            ->assertInertia(fn (Assert $page) => $page
                ->where('metaManagement.connection.facebook_profile_picture_url', 'https://scontent.xx.fbcdn.net/page.jpg')
                ->where('metaManagement.connection.instagram_profile_picture_url', null));

        Http::assertSentCount(2);
    }

    public function test_the_callback_rejects_missing_mismatched_expired_and_reused_oauth_state(): void
    {
        $client = Client::factory()->create();
        $this->signInAsAdmin();

        $this->get(route('clients.meta.callback', ['state' => 'unexpected', 'code' => 'test-code']))
            ->assertRedirect(route('home'));

        $state = $this->startFlow($client);
        $this->get(route('clients.meta.callback', ['state' => 'different', 'code' => 'test-code']))
            ->assertRedirect(route('home'));
        $this->travel(11)->minutes();
        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect(route('home'));
        $this->travelBack();

        $state = $this->startFlow($client);
        $this->get(route('clients.meta.callback', ['state' => $state, 'error' => 'access_denied']))
            ->assertRedirect($this->managementUrl($client));
        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect(route('home'));

        Http::assertNothingSent();
        $this->assertDatabaseCount('client_meta_connections', 0);
    }

    public function test_selections_cannot_be_reused_for_another_client_or_submit_an_unlisted_page(): void
    {
        $client = Client::factory()->create();
        $unrelated = Client::factory()->create();
        $this->signInAsAdmin();
        $this->fakeAuthorization();

        $state = $this->startFlow($client);
        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect($this->managementUrl($client));

        $this->post(route('clients.meta.add.store'), ['page_id' => '12345678910'])
            ->assertRedirect(route('home'));
        $this->assertDatabaseCount('clients', 2);

        $this->post(route('clients.meta.store', $unrelated), ['page_id' => '12345678910'])
            ->assertRedirect($this->managementUrl($unrelated));
        $this->get($this->managementUrl($unrelated))
            ->assertInertia(fn (Assert $page) => $page->has('metaManagement.choices', 0));
        $this->from($this->managementUrl($client))
            ->post(route('clients.meta.store', $client), ['page_id' => '9999999'])
            ->assertRedirect($this->managementUrl($client))
            ->assertSessionHasErrors('page_id');
        $this->assertDatabaseCount('client_meta_connections', 0);
        $this->assertNoPageTokenCheck();
    }

    public function test_missing_permissions_do_not_make_accounts_selectable(): void
    {
        $client = Client::factory()->create();
        $this->signInAsAdmin();
        $this->fakeAuthorization(['pages_show_list']);

        $state = $this->startFlow($client);
        $this->get(route('clients.meta.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect($this->managementUrl($client))
            ->assertInertiaFlash(
                'toast.message',
                'Meta did not grant pages_read_engagement, pages_manage_posts, instagram_basic, instagram_content_publish. Review these permissions in Meta and connect again.',
            );

        $this->get($this->managementUrl($client))
            ->assertInertia(fn (Assert $page) => $page->has('metaManagement.choices', 0));
        Http::assertNotSent(fn (MetaRequest $request) => str_contains($request->url(), '/me/accounts'));
    }

    public function test_token_checks_mark_explicitly_invalid_tokens_and_disconnect_deletes_only_the_selected_connection(): void
    {
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $connection = $this->connectedClient($client);
        $otherConnection = $this->connectedClient($other);
        $this->signInAsAdmin();

        Http::fake(['*/debug_token*' => Http::sequence()
            ->push(['error' => ['code' => 2]], 503)
            ->push(['data' => ['is_valid' => false]])]);

        $this->post(route('clients.meta.check', $client))->assertRedirect($this->managementUrl($client));
        $this->assertFalse($connection->refresh()->needs_reconnect);

        $this->post(route('clients.meta.check', $client))->assertRedirect($this->managementUrl($client));
        $this->assertTrue($connection->refresh()->needs_reconnect);

        $this->delete(route('clients.meta.destroy', $client))->assertRedirect($this->managementUrl($client));
        $this->assertModelMissing($connection);
        $this->assertModelExists($otherConnection);
    }

    public function test_only_admins_can_manage_connections_and_team_sees_only_assigned_client_metadata(): void
    {
        $assigned = Client::factory()->create();
        $unassigned = Client::factory()->create();
        $this->connectedClient($assigned);
        $this->connectedClient($unassigned);
        $member = User::factory()->create(['role' => UserRole::Team]);
        $member->assignedClients()->attach($assigned);

        $this->get(route('clients.meta.show', $assigned))->assertRedirect(route('login'));
        $this->get($this->managementUrl($assigned))->assertRedirect(route('login'));
        $this->actingAs($member);
        $this->get(route('clients.meta.show', $assigned))->assertForbidden();
        $this->get($this->managementUrl($assigned))->assertForbidden();
        $this->get($this->managementUrl($unassigned))->assertNotFound();
        $this->post(route('clients.meta.start', $assigned))->assertForbidden();
        $this->post(route('clients.meta.add.start'))->assertForbidden();
        $this->get(route('clients.meta.add.show'))->assertForbidden();
        $this->post(route('clients.meta.add.store'))->assertForbidden();
        $this->get(route('clients.meta.callback'))->assertForbidden();
        $this->post(route('clients.meta.store', $assigned))->assertForbidden();
        $this->post(route('clients.meta.check', $assigned))->assertForbidden();
        $this->delete(route('clients.meta.destroy', $assigned))->assertForbidden();

        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('sidebarClients', 1)
                ->where('sidebarClients.0.id', $assigned->id)
                ->where('sidebarClients.0.meta_connection.facebook_page_name', 'Mixasian Studio'));
        Http::assertNothingSent();
    }

    public function test_sidebar_lists_client_accounts_in_name_order_and_respects_team_assignments(): void
    {
        $connected = Client::factory()->create(['name' => 'Alpha']);
        $unconnected = Client::factory()->create(['name' => 'Beta', 'is_active' => false]);
        $unassigned = Client::factory()->create(['name' => 'Gamma']);
        $this->connectedClient($connected);

        $member = User::factory()->create(['role' => UserRole::Team]);
        $member->assignedClients()->attach([$unconnected->id, $connected->id]);
        $this->actingAs($member);
        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('sidebarClients', 2)
                ->where('sidebarClients.0.id', $connected->id)
                ->where('sidebarClients.0.meta_connection', [
                    'facebook_page_name' => 'Mixasian Studio',
                    'instagram_username' => 'mixasian.studio',
                ])
                ->where('sidebarClients.1.id', $unconnected->id)
                ->where('sidebarClients.1.meta_connection', null)
                ->missing('clientProfilePictures'));
        $this->get(route('clients.show', ['client' => $connected, 'tab' => 'detail']))
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'detail'));
        $this->get(route('clients.show', ['client' => $unassigned, 'tab' => 'detail']))->assertNotFound();

        $this->signInAsAdmin();
        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('sidebarClients', 3)
                ->where('sidebarClients.2.id', $unassigned->id));
        Http::assertNothingSent();
    }

    public function test_client_list_defers_pictures_for_assigned_clients_and_keeps_working_on_meta_failure(): void
    {
        $assigned = Client::factory()->create();
        $unavailable = Client::factory()->create();
        $unassigned = Client::factory()->create();
        $this->connectedClient($assigned);
        $this->connectedClient($unavailable)->update(['facebook_page_id' => '55555555']);
        $this->connectedClient($unassigned)->update(['facebook_page_id' => '66666666']);

        $member = User::factory()->create(['role' => UserRole::Team]);
        $member->assignedClients()->attach([$assigned->id, $unavailable->id]);
        $this->actingAs($member);

        $failedConnection = Http::failedConnection();
        $failedAttempts = 0;
        Http::fake([
            '*/12345678910?*' => Http::response([
                'picture' => ['data' => ['url' => 'https://scontent.xx.fbcdn.net/page.jpg']],
                'instagram_business_account' => [
                    'id' => '98765432101',
                    'profile_picture_url' => 'https://scontent.xx.fbcdn.net/instagram.jpg',
                ],
            ]),
            '*/55555555?*' => function (MetaRequest $request) use ($failedConnection, &$failedAttempts) {
                $failedAttempts++;

                return $failedConnection($request);
            },
        ]);

        $page = $this->get(route('home'))
            ->assertInertia(fn (Assert $props) => $props
                ->has('sidebarClients', 2)
                ->missing('clientProfilePictures'));

        Http::assertNothingSent();

        $page->assertInertia(fn (Assert $props) => $props
            ->loadDeferredProps(fn (Assert $deferred) => $deferred
                ->has('clientProfilePictures', 2)
                ->where("clientProfilePictures.{$assigned->id}.pictures", [
                    'facebook_profile_picture_url' => 'https://scontent.xx.fbcdn.net/page.jpg',
                    'instagram_profile_picture_url' => 'https://scontent.xx.fbcdn.net/instagram.jpg',
                ])
                ->where("clientProfilePictures.{$unavailable->id}.pictures", [
                    'facebook_profile_picture_url' => null,
                    'instagram_profile_picture_url' => null,
                ])
                ->missing("clientProfilePictures.{$unassigned->id}")));

        $this->get(route('home'))
            ->assertInertia(fn (Assert $props) => $props
                ->loadDeferredProps(fn (Assert $deferred) => $deferred
                    ->has('clientProfilePictures', 2)
                    ->missing("clientProfilePictures.{$unassigned->id}")));
        Http::assertSentCount(1);
        $this->assertSame(1, $failedAttempts);
    }

    public function test_an_unconfigured_app_shows_setup_state_without_redirecting_to_meta(): void
    {
        $client = Client::factory()->create();
        $this->signInAsAdmin();
        config(['services.meta.app_secret' => null]);

        $this->get($this->managementUrl($client))
            ->assertInertia(fn (Assert $page) => $page->where('metaManagement.configured', false));
        $this->post(route('clients.meta.start', $client))->assertRedirect($this->managementUrl($client));
        Http::assertNothingSent();
    }

    public function test_avatar_once_props_follow_navigation_and_the_current_client_access_scope(): void
    {
        $member = User::factory()->create();
        $client = Client::factory()->create();
        $private = Client::factory()->create();
        $this->connectedClient($client);
        $this->connectedClient($private)->update(['facebook_page_id' => '66666666']);
        $member->assignedClients()->attach($client);
        $this->actingAs($member);
        Http::fake(['*/12345678910?*' => Http::response($this->profilePictureResponse('initial'))]);

        $dashboard = $this->get(route('home'), $this->avatarHeaders())->assertOk();
        $onceKey = array_key_first($dashboard->json('onceProps'));
        $this->assertSame('clientProfilePictures', $dashboard->json('onceProps')[$onceKey]['prop']);
        $dashboard->assertJsonPath('deferredProps.client-profile-pictures', ['clientProfilePictures']);

        $this->avatarSnapshot(route('home'), 'home')
            ->assertJsonPath("props.clientProfilePictures.{$client->id}.pictures.facebook_profile_picture_url", 'https://scontent.xx.fbcdn.net/initial-facebook.jpg')
            ->assertJsonMissingPath("props.clientProfilePictures.{$private->id}");

        $headers = $this->avatarHeaders(['X-Inertia-Except-Once-Props' => $onceKey]);
        foreach ([route('home'), route('clients.show', ['client' => $client, 'tab' => 'detail'])] as $url) {
            $response = $this->get($url, $headers)->assertOk()
                ->assertJsonMissingPath('deferredProps.client-profile-pictures')
                ->assertJsonMissingPath('props.clientProfilePictures');
            $this->assertSame('clientProfilePictures', $response->json('onceProps')[$onceKey]['prop']);
        }

        $member->assignedClients()->detach($client);
        $this->get(route('home'), $headers)->assertOk()
            ->assertJsonPath('props.sidebarClients', [])
            ->assertJsonPath('props.clientProfilePictures', [])
            ->assertJsonMissingPath('onceProps')
            ->assertJsonMissingPath('deferredProps.client-profile-pictures');
        Http::assertSentCount(1);
    }

    public function test_reconnecting_the_same_accounts_refreshes_a_warm_avatar_cache(): void
    {
        $client = Client::factory()->create();
        $connection = $this->connectedClient($client);
        $this->signInAsAdmin();
        Http::fake([
            '*/12345678910?*' => Http::sequence()
                ->push($this->profilePictureResponse('initial'))
                ->push($this->profilePictureResponse('updated')),
            '*/debug_token?*' => Http::response(['data' => ['app_id' => '12345', 'is_valid' => true]]),
        ]);

        $before = $this->avatarSnapshot(route('home'), 'home');
        $onceKey = array_key_first($before->json('onceProps'));
        $identity = $before->json('props.sidebarClients.0.avatar_key');
        $before->assertJsonPath("props.clientProfilePictures.{$client->id}.pictures.facebook_profile_picture_url", 'https://scontent.xx.fbcdn.net/initial-facebook.jpg');

        $this->storeAvatarConnection($client, $connection->only([
            'facebook_page_id', 'facebook_page_name', 'instagram_account_id', 'instagram_username', 'access_token',
        ]));

        $this->get(route('home'), $this->avatarHeaders(['X-Inertia-Except-Once-Props' => $onceKey]))
            ->assertOk()
            ->assertJsonPath('props.sidebarClients.0.avatar_key', $identity)
            ->assertJsonMissingPath('props.clientProfilePictures')
            ->assertJsonPath('deferredProps.client-profile-pictures', ['clientProfilePictures']);

        $after = $this->avatarSnapshot(route('home'), 'home');
        $this->assertNotSame($onceKey, array_key_first($after->json('onceProps')));
        $after->assertJsonPath("props.clientProfilePictures.{$client->id}.pictures.facebook_profile_picture_url", 'https://scontent.xx.fbcdn.net/updated-facebook.jpg')
            ->assertJsonPath("props.clientProfilePictures.{$client->id}.pictures.instagram_profile_picture_url", 'https://scontent.xx.fbcdn.net/updated-instagram.jpg');
        Http::assertSentCount(3);
    }

    public function test_replacing_or_disconnecting_an_account_invalidates_only_its_avatar_data(): void
    {
        $client = Client::factory()->create(['name' => 'Alpha']);
        $other = Client::factory()->create(['name' => 'Beta']);
        $this->connectedClient($client);
        $this->connectedClient($other)->update(['facebook_page_id' => '44444444']);
        $this->signInAsAdmin();
        Http::fake([
            '*/12345678910?*' => Http::response($this->profilePictureResponse('initial')),
            '*/44444444?*' => Http::response($this->profilePictureResponse('unchanged')),
            '*/55555555?*' => Http::response($this->profilePictureResponse('replacement', '88888888')),
            '*/debug_token?*' => Http::response(['data' => ['app_id' => '12345', 'is_valid' => true]]),
        ]);

        $before = $this->avatarSnapshot(route('home'), 'home');
        $before->assertJsonPath("props.clientProfilePictures.{$client->id}.pictures.facebook_profile_picture_url", 'https://scontent.xx.fbcdn.net/initial-facebook.jpg');
        $previousIdentity = $before->json('props.sidebarClients.0.avatar_key');

        $this->storeAvatarConnection($client, [
            'facebook_page_id' => '55555555',
            'facebook_page_name' => 'Replacement Page',
            'instagram_account_id' => '88888888',
            'instagram_username' => 'replacement',
            'access_token' => 'synthetic-replacement-token',
        ]);

        $after = $this->avatarSnapshot(route('home'), 'home');
        $this->assertNotSame($previousIdentity, $after->json('props.sidebarClients.0.avatar_key'));
        $after->assertJsonPath("props.clientProfilePictures.{$client->id}.pictures.facebook_profile_picture_url", 'https://scontent.xx.fbcdn.net/replacement-facebook.jpg')
            ->assertJsonPath("props.clientProfilePictures.{$client->id}.pictures.instagram_profile_picture_url", 'https://scontent.xx.fbcdn.net/replacement-instagram.jpg')
            ->assertJsonPath("props.clientProfilePictures.{$other->id}.pictures.facebook_profile_picture_url", 'https://scontent.xx.fbcdn.net/unchanged-facebook.jpg');

        $this->delete(route('clients.meta.destroy', $client))->assertRedirect($this->managementUrl($client));
        $this->avatarSnapshot(route('home'), 'home')
            ->assertJsonPath('props.sidebarClients.0.meta_connection', null)
            ->assertJsonPath('props.sidebarClients.0.avatar_key', null)
            ->assertJsonMissingPath("props.clientProfilePictures.{$client->id}")
            ->assertJsonPath("props.clientProfilePictures.{$other->id}.pictures.facebook_profile_picture_url", 'https://scontent.xx.fbcdn.net/unchanged-facebook.jpg');
        Http::assertSentCount(4);
    }

    /** @param array<string, string> $headers */
    private function avatarHeaders(array $headers = []): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()) ?? '',
            ...$headers,
        ];
    }

    private function avatarSnapshot(string $url, string $component): TestResponse
    {
        return $this->get($url, $this->avatarHeaders([
            'X-Inertia-Partial-Component' => $component,
            'X-Inertia-Partial-Data' => 'clientProfilePictures',
        ]))->assertOk();
    }

    /** @param array<string, mixed> $pair */
    private function storeAvatarConnection(Client $client, array $pair): void
    {
        $this->withSession([ClientMetaSession::KEY => [
            'client_id' => $client->id,
            'user_id' => auth()->id(),
            'expires_at' => now()->addMinutes(10)->timestamp,
            'eligible_choices' => Crypt::encryptString(json_encode([$pair], JSON_THROW_ON_ERROR)),
        ]])->post(route('clients.meta.store', $client), ['page_id' => $pair['facebook_page_id']])
            ->assertRedirect($this->managementUrl($client));
    }

    /** @return array<string, mixed> */
    private function profilePictureResponse(string $prefix, string $instagramId = '98765432101'): array
    {
        return [
            'picture' => ['data' => ['url' => "https://scontent.xx.fbcdn.net/$prefix-facebook.jpg"]],
            'instagram_business_account' => [
                'id' => $instagramId,
                'profile_picture_url' => "https://scontent.xx.fbcdn.net/$prefix-instagram.jpg",
            ],
        ];
    }

    private function managementUrl(Client $client): string
    {
        return route('clients.show', ['client' => $client, 'tab' => 'meta']);
    }

    private function signInAsAdmin(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
    }

    private function startFlow(?Client $client = null): string
    {
        $url = $client === null ? route('clients.meta.add.start') : route('clients.meta.start', $client);
        $response = $this->post($url, [], ['X-Inertia' => 'true']);
        $response->assertStatus(409);
        $location = $response->headers->get('X-Inertia-Location');
        $this->assertSame('www.facebook.com', parse_url($location, PHP_URL_HOST));
        $query = parse_url($location, PHP_URL_QUERY);
        if (! is_string($query)) {
            $this->fail('Meta authorization URL must include query parameters.');
        }

        parse_str($query, $parameters);
        $this->assertSame('54321', $parameters['config_id']);
        $this->assertSame('https://mixasian.example/meta/callback', $parameters['redirect_uri']);
        $this->assertSame('code', $parameters['response_type']);

        $state = $parameters['state'] ?? null;
        if (! is_string($state)) {
            $this->fail('Meta authorization URL must include a single state string.');
        }
        $this->assertSame(64, strlen($state));

        return $state;
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<array<string, mixed>>  $additionalPages
     * @param  list<array<string, mixed>>  $granularScopes
     */
    private function fakeAuthorization(
        array $permissions = MetaGraph::PUBLISH_PERMISSIONS,
        array $additionalPages = [],
        bool $includeEligiblePage = true,
        array $granularScopes = [],
    ): void {
        Http::fake([
            '*/debug_token?input_token=synthetic-long-user-token' => Http::response(['data' => [
                'app_id' => '12345',
                'is_valid' => true,
                'granular_scopes' => $granularScopes,
            ]]),
            '*/oauth/access_token*' => Http::sequence()
                ->push(['access_token' => 'synthetic-short-user-token'])
                ->push(['access_token' => 'synthetic-long-user-token']),
            '*/me/permissions?*' => Http::response(['data' => array_map(fn (string $permission) => [
                'permission' => $permission, 'status' => 'granted',
            ], $permissions)]),
            '*/me/accounts?*' => Http::response(['data' => [
                [
                    'id' => '11111111222',
                    'name' => 'Page without publishing permission',
                    'tasks' => ['ANALYZE'],
                    'access_token' => 'another-test-token',
                    'instagram_business_account' => ['id' => '54443', 'username' => 'another.page'],
                ],
                ...($includeEligiblePage ? [[
                    'id' => '12345678910',
                    'name' => 'Mixasian Studio',
                    'tasks' => ['CREATE_CONTENT'],
                    'access_token' => 'synthetic-page-token',
                    ...$this->profilePictureResponse('authorized'),
                    'instagram_business_account' => [
                        ...$this->profilePictureResponse('authorized')['instagram_business_account'],
                        'username' => 'mixasian.studio',
                    ],
                ]] : []),
                ...$additionalPages,
            ]]),
        ]);
    }

    /** @return array<string, mixed> */
    private function partnerPage(): array
    {
        return [
            'id' => '24681012',
            'name' => 'Partner Studio',
            'tasks' => ['CREATE_CONTENT'],
            'access_token' => 'partner-page-token',
            'picture' => ['data' => ['url' => 'https://scontent.xx.fbcdn.net/partner.jpg', 'is_silhouette' => true]],
            'instagram_business_account' => [
                'id' => '10111213',
                'username' => 'partner.studio',
                'profile_picture_url' => 'https://scontent.xx.fbcdn.net/partner-ig.jpg?oe=test-signature',
            ],
        ];
    }

    private function assertNoPageTokenCheck(): void
    {
        Http::assertNotSent(fn (MetaRequest $request) => str_contains($request->url(), '/debug_token')
            && ! str_contains($request->url(), 'input_token=synthetic-long-user-token'));
    }

    private function connectedClient(Client $client): ClientMetaConnection
    {
        return $client->metaConnection()->create([
            'facebook_page_id' => '12345678910',
            'facebook_page_name' => 'Mixasian Studio',
            'instagram_account_id' => '98765432101',
            'instagram_username' => 'mixasian.studio',
            'access_token' => 'synthetic-page-token',
            'checked_at' => now(),
            'needs_reconnect' => false,
        ]);
    }
}
