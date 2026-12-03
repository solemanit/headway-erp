<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\BaseNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationsApiTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------ BaseNotification

    public function test_base_notification_payload_and_channels(): void
    {
        $user = User::factory()->create();
        $notification = new PaymentReceivedTestNotification('RCT-2026-000001', '/payments/1');

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame(['database'], $notification->via($user));
        $this->assertSame([
            'title' => 'Payment received',
            'message' => 'Receipt RCT-2026-000001 was recorded.',
            'url' => '/payments/1',
            'icon' => 'receipt',
            'level' => 'success',
        ], $notification->toArray($user));
    }

    public function test_mail_channel_is_added_when_the_notification_defines_to_mail(): void
    {
        $user = User::factory()->create();
        $mailable = new InstallmentDueTestNotification;

        $this->assertSame(['database', 'mail'], $mailable->via($user));
        // Students are notified on an e-mail route only (no database row).
        $this->assertSame(['mail'], $mailable->via((new AnonymousNotifiable)->route('mail', 'student@example.test')));
        $this->assertSame([], $mailable->via(new AnonymousNotifiable));
    }

    public function test_defaults_and_invalid_levels_fall_back_to_info(): void
    {
        $user = User::factory()->create();

        $payload = (new InstallmentDueTestNotification)->toArray($user);

        $this->assertNull($payload['url']);
        $this->assertSame('bell', $payload['icon']);
        $this->assertSame('info', $payload['level']);
    }

    public function test_notifications_are_stored_for_users_and_mailed(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.test']);

        $user->notify(new InstallmentDueTestNotification);
        Notification::route('mail', 'student@example.test')->notify(new InstallmentDueTestNotification);

        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame(1, DatabaseNotification::query()->count());
        $this->assertSame('Installment due', $user->notifications()->first()->data['title']);
    }

    // ------------------------------------------------------ authentication

    public function test_every_endpoint_requires_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->assertApiError($this->getJson('/api/v1/notifications'), 401);
        $this->assertApiError($this->getJson('/api/v1/notifications/unread-count'), 401);
        $this->assertApiError($this->postJson("/api/v1/notifications/{$id}/read"), 401);
        $this->assertApiError($this->postJson('/api/v1/notifications/read-all'), 401);
        $this->assertApiError($this->deleteJson("/api/v1/notifications/{$id}"), 401);
    }

    public function test_deactivated_users_are_blocked(): void
    {
        $this->actingAsUserWithPermissions([], ['status' => UserStatus::Inactive]);

        $this->assertApiError($this->getJson('/api/v1/notifications'), 403);
    }

    // ------------------------------------------------------ listing

    public function test_lists_only_the_users_own_notifications_newest_first(): void
    {
        $user = $this->actingAsUserWithPermissions([]);
        $other = User::factory()->create();

        $this->travelTo(now()->subHours(2));
        $user->notify(new PaymentReceivedTestNotification('RCT-2026-000001', '/payments/1'));
        $this->travelBack();
        $user->notify(new PaymentReceivedTestNotification('RCT-2026-000002', '/payments/2'));
        $other->notify(new PaymentReceivedTestNotification('RCT-2026-000099', '/payments/99'));

        $response = $this->assertApiSuccess($this->getJson('/api/v1/notifications'));

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.message', 'Receipt RCT-2026-000002 was recorded.')
            ->assertJsonPath('data.1.message', 'Receipt RCT-2026-000001 was recorded.')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread_count', 2)
            ->assertJsonPath('meta.current_page', 1);

        $first = $response->json('data.0');
        $this->assertSame([
            'id', 'type', 'title', 'message', 'url', 'icon', 'level', 'is_read', 'read_at', 'created_at',
        ], array_keys($first));
        $this->assertSame('payment_received_test_notification', $first['type']);
        $this->assertSame('Payment received', $first['title']);
        $this->assertSame('/payments/2', $first['url']);
        $this->assertSame('receipt', $first['icon']);
        $this->assertSame('success', $first['level']);
        $this->assertFalse($first['is_read']);
        $this->assertNull($first['read_at']);
        $this->assertNotNull($first['created_at']);
    }

    public function test_unread_filter_and_pagination(): void
    {
        $user = $this->actingAsUserWithPermissions([]);
        foreach (range(1, 3) as $i) {
            $user->notify(new PaymentReceivedTestNotification("RCT-{$i}", "/payments/{$i}"));
        }
        $user->notifications()->latest()->first()->markAsRead();

        $this->getJson('/api/v1/notifications?filter[unread]=1')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.is_read', false);
        $this->getJson('/api/v1/notifications?filter[unread]=0')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_read', true);
        $this->getJson('/api/v1/notifications?per_page=2&page=2')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.last_page', 2)->assertJsonPath('meta.per_page', 2);
    }

    public function test_users_without_any_permission_still_see_their_notifications(): void
    {
        $user = $this->actingAsUserWithPermissions([]);
        $user->notify(new InstallmentDueTestNotification);

        $this->assertApiSuccess($this->getJson('/api/v1/notifications'))->assertJsonCount(1, 'data');
    }

    public function test_unread_count(): void
    {
        $user = $this->actingAsUserWithPermissions([]);
        User::factory()->create()->notify(new InstallmentDueTestNotification);
        $user->notify(new InstallmentDueTestNotification);
        $user->notify(new InstallmentDueTestNotification);
        $user->notifications()->first()->markAsRead();

        $this->assertApiSuccess($this->getJson('/api/v1/notifications/unread-count'))
            ->assertJsonPath('data.count', 1);
    }

    // ------------------------------------------------------ actions

    public function test_mark_as_read(): void
    {
        $user = $this->actingAsUserWithPermissions([]);
        $user->notify(new InstallmentDueTestNotification);
        $notification = $user->notifications()->first();

        $this->assertApiSuccess($this->postJson("/api/v1/notifications/{$notification->id}/read"))
            ->assertJsonPath('message', 'Notification marked as read.')
            ->assertJsonPath('data.id', $notification->id)
            ->assertJsonPath('data.is_read', true);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_cannot_read_or_delete_another_users_notification(): void
    {
        $this->actingAsUserWithPermissions([]);
        $other = User::factory()->create();
        $other->notify(new InstallmentDueTestNotification);
        $foreign = $other->notifications()->first();

        $this->assertApiError($this->postJson("/api/v1/notifications/{$foreign->id}/read"), 404);
        $this->assertApiError($this->deleteJson("/api/v1/notifications/{$foreign->id}"), 404);

        $this->assertNull($foreign->fresh()->read_at);
        $this->assertDatabaseHas('notifications', ['id' => $foreign->id]);
    }

    public function test_unknown_or_malformed_ids_are_not_found(): void
    {
        $this->actingAsUserWithPermissions([]);

        $this->assertApiError($this->postJson('/api/v1/notifications/'.Str::uuid().'/read'), 404);
        $this->assertApiError($this->postJson('/api/v1/notifications/not-a-uuid/read'), 404);
        $this->assertApiError($this->deleteJson('/api/v1/notifications/123'), 404);
    }

    public function test_mark_all_as_read_only_touches_the_users_notifications(): void
    {
        $user = $this->actingAsUserWithPermissions([]);
        $other = User::factory()->create();
        $user->notify(new InstallmentDueTestNotification);
        $user->notify(new InstallmentDueTestNotification);
        $other->notify(new InstallmentDueTestNotification);

        $this->assertApiSuccess($this->postJson('/api/v1/notifications/read-all'))
            ->assertJsonPath('message', 'All notifications marked as read.')
            ->assertJsonPath('data.updated', 2);

        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_delete_own_notification(): void
    {
        $user = $this->actingAsUserWithPermissions([]);
        $user->notify(new InstallmentDueTestNotification);
        $notification = $user->notifications()->first();

        $this->assertApiSuccess($this->deleteJson("/api/v1/notifications/{$notification->id}"))
            ->assertJsonPath('message', 'Notification deleted.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);
    }

    public function test_switching_users_switches_the_inbox(): void
    {
        $first = $this->actingAsUserWithPermissions([]);
        $second = User::factory()->create();
        $first->notify(new InstallmentDueTestNotification);
        $second->notify(new PaymentReceivedTestNotification('RCT-1', '/payments/1'));
        $second->notify(new PaymentReceivedTestNotification('RCT-2', '/payments/2'));

        $this->getJson('/api/v1/notifications')->assertJsonCount(1, 'data');

        Sanctum::actingAs($second);
        $this->getJson('/api/v1/notifications')->assertJsonCount(2, 'data')->assertJsonPath('data.0.type', 'payment_received_test_notification');
    }
}

final class PaymentReceivedTestNotification extends BaseNotification
{
    public function __construct(private readonly string $receiptNo, private readonly string $path) {}

    public function title(object $notifiable): string
    {
        return 'Payment received';
    }

    public function message(object $notifiable): string
    {
        return "Receipt {$this->receiptNo} was recorded.";
    }

    public function url(object $notifiable): ?string
    {
        return $this->path;
    }

    public function icon(object $notifiable): string
    {
        return 'receipt';
    }

    public function level(object $notifiable): string
    {
        return self::LEVEL_SUCCESS;
    }
}

final class InstallmentDueTestNotification extends BaseNotification
{
    public function title(object $notifiable): string
    {
        return 'Installment due';
    }

    public function message(object $notifiable): string
    {
        return 'Your installment is due soon.';
    }

    public function level(object $notifiable): string
    {
        return 'urgent';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Installment due')->line('Your installment is due soon.');
    }
}
