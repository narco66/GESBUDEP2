<?php

namespace Tests\Feature;

use App\Livewire\Notifications\Bell;
use App\Models\Need;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Notifications\WorkflowPendingNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_clicking_notification_redirects_to_related_record(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::query()->create([
            'username' => 'notif.nav',
            'email' => 'notif.nav@ceeac.int',
            'display_name' => 'Notif Nav',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $instance = WorkflowInstance::query()->where('entity_type', 'Need')->firstOrFail();
        $need = Need::query()->findOrFail($instance->entity_id);

        Notification::send($user, new WorkflowPendingNotification($instance, "Action « submit » requise sur {$need->reference}."));

        $notification = $user->fresh()->notifications()->sole();
        $this->assertNotNull($notification);

        $this->actingAs($user);

        Livewire::test(Bell::class)
            ->call('openNotification', $notification->id)
            ->assertRedirect(route('depense.besoins.show', $need));

        $this->assertNotNull($notification->fresh()->read_at);
    }
}
