<?php

namespace Tests\Unit\Services;

use App\Models\Commitment;
use App\Models\Need;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Notifications\WorkflowPendingNotification;
use App\Services\NotificationLinkResolver;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationLinkResolverTest extends TestCase
{
    use RefreshDatabase;

    private NotificationLinkResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->resolver = app(NotificationLinkResolver::class);
    }

    public function test_resolves_need_from_entity_id(): void
    {
        $need = Need::query()->firstOrFail();

        $url = $this->resolver->resolve([
            'entity_type' => 'Need',
            'entity_id' => $need->id,
        ]);

        $this->assertSame(route('depense.besoins.show', $need), $url);
    }

    public function test_resolves_commitment_from_reference(): void
    {
        $commitment = Commitment::query()->firstOrFail();

        $url = $this->resolver->resolve([
            'entity_type' => 'Commitment',
            'reference' => $commitment->reference,
        ]);

        $this->assertSame(route('depense.engagements.show', $commitment), $url);
    }

    public function test_workflow_pending_notification_payload_is_navigable(): void
    {
        $instance = WorkflowInstance::query()->where('entity_type', 'Need')->firstOrFail();
        $need = Need::query()->findOrFail($instance->entity_id);
        $user = User::query()->create([
            'username' => 'notif.test',
            'email' => 'notif.test@ceeac.int',
            'display_name' => 'Notif Test',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Notification::send($user, new WorkflowPendingNotification(
            $instance,
            'Action requise',
        ));

        $data = $user->fresh()->notifications()->sole()->data;

        $this->assertSame('Need', $data['entity_type'] ?? null);
        $this->assertSame($need->id, $data['entity_id'] ?? null);
        $this->assertSame(route('depense.besoins.show', $need), $this->resolver->resolve($data));
    }
}
