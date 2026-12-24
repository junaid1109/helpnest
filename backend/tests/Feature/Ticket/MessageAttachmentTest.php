<?php

namespace Tests\Feature\Ticket;

use App\Models\MessageAttachment;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessageAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $agent;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
        $this->agent = User::factory()->create();
        $this->workspace->members()->attach($this->agent->id, ['role' => 'agent']);
        $this->ticket = Ticket::factory()->for($this->workspace)->create();

        Sanctum::actingAs($this->agent);
    }

    private function send(array $payload)
    {
        return $this->post("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/messages", $payload, ['Accept' => 'application/json']);
    }

    public function test_files_are_stored_privately_and_listed_on_the_message(): void
    {
        $response = $this->send([
            'body' => 'Screenshot and log attached.',
            'attachments' => [
                UploadedFile::fake()->image('checkout.png', 800, 600),
                UploadedFile::fake()->create('server.log', 12, 'text/plain'),
            ],
        ])
            ->assertCreated()
            ->assertJsonCount(2, 'attachments')
            ->assertJsonPath('attachments.0.name', 'checkout.png')
            ->assertJsonPath('attachments.0.mime_type', 'image/png');

        $attachment = MessageAttachment::firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertStringStartsWith("attachments/{$this->workspace->id}/{$this->ticket->id}/", $attachment->path);
        $this->assertStringNotContainsString('checkout', $attachment->path);
        $this->assertArrayNotHasKey('path', $response->json('attachments.0'));

        $this->getJson("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/messages")
            ->assertJsonCount(2, '0.attachments');
    }

    public function test_a_message_can_be_only_a_file(): void
    {
        $this->send(['attachments' => [UploadedFile::fake()->create('invoice.pdf', 40, 'application/pdf')]])
            ->assertCreated()
            ->assertJsonPath('body', '');

        $this->send([])->assertUnprocessable()->assertJsonPath('errors.body.0', 'Write a message or attach a file.');
    }

    public function test_large_files_and_unsafe_types_are_refused(): void
    {
        config(['helpnest.attachments.max_size_kb' => 1024]);

        $this->send(['body' => 'x', 'attachments' => [UploadedFile::fake()->create('huge.pdf', 2048, 'application/pdf')]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachments.0' => 'Each file can be at most 1 MB.']);

        $this->send(['body' => 'x', 'attachments' => [UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachments.0' => 'This type of file cannot be attached.']);

        // A real upload, so the type is read from the content rather than trusted from the name.
        $disguised = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($disguised, '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');

        $this->send(['body' => 'x', 'attachments' => [new UploadedFile($disguised, 'page.png', null, null, true)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachments.0' => 'This type of file cannot be attached.']);

        $this->assertSame(0, TicketMessage::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_at_most_five_files_per_message(): void
    {
        $files = array_map(fn (int $i) => UploadedFile::fake()->create("note{$i}.txt", 1, 'text/plain'), range(1, 6));

        $this->send(['body' => 'x', 'attachments' => $files])
            ->assertUnprocessable()
            ->assertJsonPath('errors.attachments.0', 'Attach at most 5 files to one message.');
    }

    public function test_members_can_download_with_the_original_name(): void
    {
        $this->send(['body' => 'Log', 'attachments' => [UploadedFile::fake()->createWithContent('server.log', 'error at line 4')]])->assertCreated();
        $attachment = MessageAttachment::firstOrFail();

        $response = $this->get("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/attachments/{$attachment->id}")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('server.log');

        $this->assertSame('error at line 4', $response->streamedContent());
    }

    public function test_an_attachment_is_only_reachable_through_its_own_ticket(): void
    {
        $this->send(['body' => 'Log', 'attachments' => [UploadedFile::fake()->create('a.txt', 1, 'text/plain')]])->assertCreated();
        $attachment = MessageAttachment::firstOrFail();
        $other = Ticket::factory()->for($this->workspace)->create();

        $this->getJson("/api/v1/workspaces/acme/tickets/{$other->number}/attachments/{$attachment->id}")->assertNotFound();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/workspaces/acme/tickets/{$this->ticket->number}/attachments/{$attachment->id}")->assertNotFound();
    }

    public function test_deleting_a_message_deletes_its_files(): void
    {
        $this->send(['body' => 'Log', 'attachments' => [UploadedFile::fake()->create('a.txt', 1, 'text/plain')]])->assertCreated();
        $path = MessageAttachment::firstOrFail()->path;

        TicketMessage::firstOrFail()->delete();

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, MessageAttachment::count());
    }
}
