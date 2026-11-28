<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TeamInvitationNotification;
use App\Notifications\TicketCommentedNotification;
use App\Notifications\TicketCreatedNotification;
use App\Notifications\TicketStatusChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, ?Organization $organization = null, ?string $email = null): User
    {
        $organization ??= Organization::create(['name' => fake()->company(), 'slug' => fake()->unique()->slug()]);
        $user = User::factory()->create(['organization_id' => $organization->id, 'email' => $email ?? fake()->unique()->safeEmail()]);
        $organization->members()->attach($user, ['role' => $role]);

        return $user;
    }

    private function ticket(User $requester, array $overrides = []): Ticket
    {
        return $requester->organization->tickets()->create($overrides + [
            'requester_id' => $requester->id,
            'number' => 'TK-'.strtoupper(fake()->unique()->bothify('????####')),
            'subject' => '無法登入',
            'description' => '登入時顯示錯誤。',
            'priority' => 'normal',
            'category' => 'technical',
        ]);
    }

    public function test_registration_creates_a_workspace_and_owner_membership(): void
    {
        $this->post('/register', ['name' => '新用戶', 'company' => '新公司', 'email' => 'new@example.test', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertRedirect(route('dashboard'));

        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertDatabaseHas('organization_memberships', ['user_id' => $user->id, 'organization_id' => $user->organization_id, 'role' => 'owner']);
    }

    public function test_customers_only_see_their_own_tickets_and_cannot_change_status(): void
    {
        $organization = Organization::create(['name' => 'Acme', 'slug' => 'acme']);
        $customer = $this->member('customer', $organization);
        $otherCustomer = $this->member('customer', $organization);
        $ownTicket = $this->ticket($customer, ['subject' => '自己的問題']);
        $otherTicket = $this->ticket($otherCustomer, ['subject' => '別人的問題']);

        $this->actingAs($customer)->get(route('tickets.index'))->assertOk()->assertSee($ownTicket->subject)->assertDontSee($otherTicket->subject);
        $this->get(route('tickets.show', $otherTicket))->assertNotFound();
        $this->patch(route('tickets.update', $ownTicket), [])->assertForbidden();
    }

    public function test_ticket_reads_are_isolated_between_workspaces(): void
    {
        $customer = $this->member('customer');
        $differentTenant = $this->member('owner');
        $privateTicket = $this->ticket($differentTenant);

        $this->actingAs($customer)->get(route('tickets.show', $privateTicket))->assertNotFound();
    }

    public function test_customer_reply_notifies_support_and_support_reply_notifies_requester(): void
    {
        Notification::fake();
        $organization = Organization::create(['name' => 'Acme', 'slug' => 'acme']);
        $owner = $this->member('owner', $organization);
        $agent = $this->member('agent', $organization);
        $customer = $this->member('customer', $organization);
        $ticket = $this->ticket($customer);

        $this->actingAs($customer)->post(route('tickets.comments.store', $ticket), ['body' => '請協助處理'])->assertRedirect();
        Notification::assertSentTo($owner, TicketCommentedNotification::class);
        Notification::assertSentTo($agent, TicketCommentedNotification::class);

        $this->actingAs($agent)->post(route('tickets.comments.store', $ticket), ['body' => '已收到，正在查看'])->assertRedirect();
        Notification::assertSentTo($customer, TicketCommentedNotification::class);
    }

    public function test_support_status_change_notifies_requester_and_foreign_assignee_is_rejected(): void
    {
        Notification::fake();
        $customer = $this->member('customer');
        $agent = $this->member('agent', $customer->organization);
        $foreignAgent = $this->member('agent');
        $ticket = $this->ticket($customer);

        $this->actingAs($agent)->patch(route('tickets.update', $ticket), [
            'subject' => $ticket->subject, 'description' => $ticket->description, 'priority' => $ticket->priority,
            'category' => $ticket->category, 'status' => 'in_progress', 'assignee_id' => $foreignAgent->id,
        ])->assertUnprocessable();

        $this->patch(route('tickets.update', $ticket), [
            'subject' => $ticket->subject, 'description' => $ticket->description, 'priority' => $ticket->priority,
            'category' => $ticket->category, 'status' => 'in_progress', 'assignee_id' => $agent->id,
        ])->assertRedirect();
        Notification::assertSentTo($customer, TicketStatusChangedNotification::class);
    }

    public function test_owner_can_invite_a_member_and_token_is_hashed_then_consumed(): void
    {
        Notification::fake();
        $owner = $this->member('owner');

        $this->actingAs($owner)->post(route('team.invitations.store'), ['email' => 'new-agent@example.test', 'role' => 'agent'])
            ->assertRedirect();
        Notification::assertSentOnDemand(TeamInvitationNotification::class);
        $invitation = OrganizationInvitation::where('email', 'new-agent@example.test')->firstOrFail();
        $this->assertNotSame('new-agent@example.test', $invitation->token_hash);

        $notification = Notification::sent(new AnonymousNotifiable, TeamInvitationNotification::class)->first();
        $token = $notification?->plainTextToken;
        $this->assertNotNull($token);
        auth()->logout();
        $this->get(route('invitations.show', $token))->assertOk();
        $this->post(route('invitations.accept', $token), [
            'name' => '新客服', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('organization_memberships', [
            'organization_id' => $owner->organization_id, 'user_id' => User::where('email', 'new-agent@example.test')->value('id'), 'role' => 'agent',
        ]);
        $this->get(route('invitations.show', $token))->assertGone();
    }

    public function test_expired_invitation_cannot_be_accepted(): void
    {
        $owner = $this->member('owner');
        $token = str_repeat('a', 64);
        OrganizationInvitation::create([
            'organization_id' => $owner->organization_id, 'invited_by_id' => $owner->id,
            'email' => 'expired@example.test', 'role' => 'customer', 'token_hash' => hash('sha256', $token),
            'expires_at' => now()->subMinute(),
        ]);

        $this->get(route('invitations.show', $token))->assertGone();
    }

    public function test_api_requires_authentication_scopes_tickets_and_validates_creation(): void
    {
        $customer = $this->member('customer');
        $own = $this->ticket($customer);
        $foreign = $this->ticket($this->member('customer'));
        $this->getJson('/api/v1/tickets')->assertUnauthorized();

        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/tickets')->assertOk()->assertJsonFragment(['id' => $own->id])->assertJsonMissing(['id' => $foreign->id]);
        $this->getJson('/api/v1/tickets/'.$foreign->id)->assertNotFound();
        $this->postJson('/api/v1/tickets', [])->assertUnprocessable()->assertJsonValidationErrors(['subject', 'description']);
        $this->postJson('/api/v1/tickets', ['subject' => 'API 問題', 'description' => '無法使用 API'])
            ->assertCreated()->assertJsonPath('status', 'open');
    }

    public function test_customer_ticket_creation_notifies_support_team(): void
    {
        Notification::fake();
        $organization = Organization::create(['name' => 'Acme', 'slug' => 'acme']);
        $owner = $this->member('owner', $organization);
        $customer = $this->member('customer', $organization);

        $this->actingAs($customer)->post(route('tickets.store'), [
            'subject' => '付款失敗', 'description' => '付款後沒有訂單', 'priority' => 'high', 'category' => 'billing',
        ])->assertRedirect();
        Notification::assertSentTo($owner, TicketCreatedNotification::class);
    }
}
