<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Illuminate\Support\Facades\Log;

class LeadApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('X-Api-Key', 'test-key');
    }

    private function fakeSources()
    {
        Http::fake([
            '*/sources' => Http::response([
                'data' => [
                    ['code' => 'WEBSITE', 'label' => 'Site'],
                    ['code' => 'INSTAGRAM', 'label' => 'Instagram'],
                    ['code' => 'WHATSAPP', 'label' => 'WhatsApp'],
                ],
            ]),
        ]);
    }

    public function test_can_list_leads()
    {
        Lead::factory()->count(3)->create();

        $response = $this->getJson('/api/leads');

        $response->assertStatus(200);
        $response->assertJsonCount(3, 'data');
    }

    public function test_can_filter_leads_by_status()
    {
        Lead::factory()->count(2)->create(['status' => 'QUALIFIED']);
        Lead::factory()->count(3)->create(['status' => 'NEW']);

        $response = $this->getJson('/api/leads?status=QUALIFIED');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
    }

    public function test_can_filter_leads_by_status_and_source()
    {
        Lead::factory()->create(['status' => 'QUALIFIED', 'source' => 'INSTAGRAM']);
        Lead::factory()->create(['status' => 'QUALIFIED', 'source' => 'WEBSITE']);
        Lead::factory()->create(['status' => 'NEW', 'source' => 'INSTAGRAM']);

        $response = $this->getJson('/api/leads?status=QUALIFIED&source=INSTAGRAM');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
    }

    public function test_can_search_leads()
    {
        Lead::factory()->create(['name' => 'João Pereira']);
        Lead::factory()->create(['name' => 'Maria Souza']);

        $response = $this->getJson('/api/leads?search=João');

        $response->assertStatus(200);
    }

    public function test_can_show_lead()
    {
        $lead = Lead::factory()->create();

        $response = $this->getJson('/api/leads/' . $lead->id);

        $response->assertStatus(200);
        $response->assertJsonFragment(['email' => $lead->email]);
    }

    public function test_show_returns_404_when_lead_does_not_exist()
    {
        $response = $this->getJson('/api/leads/999');

        $response->assertStatus(404);
    }

    public function test_can_create_lead()
    {
        $this->fakeSources();

        $response = $this->postJson('/api/leads', [
            'name' => 'Carlos Lima',
            'email' => 'carlos.lima@example.com',
            'phone' => '(11) 91234-5678',
            'company' => 'Empresa Teste',
            'source' => 'WEBSITE',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('leads', [
            'email' => 'carlos.lima@example.com',
            'phone' => '11912345678',
        ]);
    }

    public function test_create_lead_requires_name()
    {
        $this->fakeSources();

        $response = $this->postJson('/api/leads', [
            'email' => 'sem.nome@example.com',
            'source' => 'WEBSITE',
        ]);

        $response->assertStatus(422);
    }

    public function test_create_lead_requires_valid_source()
    {
        $this->fakeSources();

        $response = $this->postJson('/api/leads', [
            'name' => 'Ana Costa',
            'email' => 'ana.costa@example.com',
            'source' => 'TELEGRAM',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('source');
    }

    public function test_can_update_lead()
    {
        $lead = Lead::factory()->create(['status' => 'NEW']);

        $response = $this->putJson('/api/leads/' . $lead->id, [
            'status' => 'CONTACTED',
            'notes' => 'Primeiro contato realizado por telefone.',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'status' => 'CONTACTED',
        ]);
    }

    public function test_can_delete_lead()
    {
        $lead = Lead::factory()->create();

        $response = $this->deleteJson('/api/leads/' . $lead->id);

        $response->assertStatus(200);
    }

    public function test_sync_command_imports_leads_from_crm()
    {
        Http::fake([
            '*/leads*' => Http::response([
                'data' => [
                    [
                        'id' => 10,
                        'name' => 'Fernanda Alves',
                        'email' => 'fernanda.alves@example.com',
                        'phone' => '11988887777',
                        'company' => null,
                        'source' => 'INSTAGRAM',
                        'status' => 'NEW',
                        'notes' => null,
                        'created_at' => '2026-05-10T14:00:00Z',
                    ],
                    [
                        'id' => 11,
                        'name' => 'Rafael Gomes',
                        'email' => 'rafael.gomes@example.com',
                        'phone' => '(21) 3333-4444',
                        'company' => 'Gomes Engenharia',
                        'source' => 'REFERRAL',
                        'status' => 'QUALIFIED',
                        'notes' => 'Indicado pelo cliente Padaria Pão Dourado.',
                        'created_at' => '2026-05-12T09:30:00Z',
                    ],
                ],
            ]),
        ]);

        $this->artisan('leads:sync')->assertExitCode(0);

        $this->assertDatabaseCount('leads', 2);
        $this->assertDatabaseHas('leads', ['external_id' => 11, 'email' => 'rafael.gomes@example.com']);
    }

    public function test_sync_keeps_status_and_notes_maintained_locally()
    {
        $lead = Lead::factory()->create([
            'external_id' => 10,
            'status' => 'PROPOSAL',
            'notes' => 'Proposta enviada em reunião.',
        ]);

        Http::fake([
            '*/leads*' => Http::response([
                'data' => [
                    [
                        'id' => 10,
                        'name' => 'Fernanda Alves',
                        'email' => 'fernanda.alves@example.com',
                        'phone' => '11988887777',
                        'company' => 'Alves Consultoria',
                        'source' => 'INSTAGRAM',
                        'status' => 'NEW',
                        'notes' => null,
                        'created_at' => '2026-05-10T14:00:00Z',
                    ],
                ],
            ]),
        ]);

        $this->artisan('leads:sync')->assertExitCode(0);

        $lead->refresh();
        $this->assertEquals('PROPOSAL', $lead->status);
        $this->assertEquals('Proposta enviada em reunião.', $lead->notes);
        $this->assertEquals('Alves Consultoria', $lead->company);
        $this->assertDatabaseCount('leads', 1);
    }

    public function test_sync_command_does_not_fail_when_crm_is_unavailable()
    {
        Http::fake([
            '*' => Http::response(['error' => 'internal_error'], 500),
        ]);

        $this->artisan('leads:sync')->assertExitCode(0);

        $this->assertDatabaseCount('leads', 0);
    }
    public function test_write_without_api_key_returns_401()
    {
        $lead = Lead::factory()->create();
        $this->flushHeaders();

        $this->putJson("/api/leads/{$lead->id}", ['notes' => 'x'])->assertStatus(401);
    }

    public function test_write_with_wrong_api_key_returns_401()
    {
        $lead = Lead::factory()->create();
        $this->flushHeaders();

        $this->withHeader('X-Api-Key', 'chave-errada')
            ->putJson("/api/leads/{$lead->id}", ['notes' => 'x'])
            ->assertStatus(401);
    }

    public function test_write_is_denied_when_api_key_is_not_configured()
    {
        config(['app.api_key' => null]);
        $lead = Lead::factory()->create();

        $this->putJson("/api/leads/{$lead->id}", ['notes' => 'x'])->assertStatus(401);
    }

    public function test_update_ignores_internal_fields()
    {
        $lead = Lead::factory()->create(['external_id' => 123]);

        $this->putJson("/api/leads/{$lead->id}", [
            'notes'       => 'nota nova',
            'external_id' => 123,
            'created_at'  => '2000-01-01 00:00:00',
        ])->assertStatus(200);

        $lead->refresh();
        $this->assertSame('nota nova', $lead->notes);
        $this->assertSame(123, $lead->external_id);
        $this->assertNotEquals('2000-01-01', $lead->created_at->toDateString());
    }

    public function test_store_ignores_internal_fields()
    {
        $this->fakeSources();

        $response = $this->postJson('/api/leads', [
            'name'        => 'Maria',
            'email'       => 'maria@example.com',
            'source'      => 'WEBSITE',
            'external_id' => 'hack',
            'raw_payload' => 'hack',
        ])->assertStatus(201);

        $lead = Lead::find($response->json('data.id'));
        $this->assertNull($lead->external_id);
        $this->assertNull($lead->raw_payload);
    }

    public function test_search_respects_status_and_source_filters()
    {
        Lead::factory()->create([
            'name' => 'Joana Teste',
            'email' => 'ana.filtro@exemplo.com',
            'company' => 'Empresa X',
            'status' => 'WON',
            'source' => 'WEBSITE',
        ]);

        Lead::factory()->create([
            'name' => 'Geraldo Lima',
            'email' => 'gegeraldo.teste@exemplo.com',
            'company' => 'Empresa Y',
            'status' => 'LOST',
            'source' => 'INSTAGRAM',
        ]);

        Lead::factory()->create([
            'name' => 'Maycon',
            'email' => 'maycon@exemplo.com',
            'company' => 'Teste A',
            'status' => 'NEW',
            'source' => 'WEBSITE',
        ]);

        $this->getJson('/api/leads?status=WON&search=teste')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Joana Teste');

        $this->getJson('/api/leads?source=INSTAGRAM&search=teste')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Geraldo Lima');
    }

    public function test_empty_filter_is_ignored()
    {
        Lead::factory()->count(3)->create();

        $this->getJson('/api/leads?status=')
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_can_update_notes_of_closed_lead()
    {
        $lead = Lead::factory()->create(['status' => 'WON']);

        $this->putJson("/api/leads/{$lead->id}", ['notes' => 'cliente pediu nota fiscal'])
            ->assertStatus(200);

        $this->assertSame('cliente pediu nota fiscal', $lead->fresh()->notes);
    }

    public function test_cannot_change_status_of_closed_lead()
    {
        $lead = Lead::factory()->create(['status' => 'WON']);

        $this->putJson("/api/leads/{$lead->id}", ['status' => 'NEW'])
            ->assertStatus(400);

        $this->assertSame('WON', $lead->fresh()->status);
    }

    public function test_update_allows_keeping_same_email()
    {
        $lead = Lead::factory()->create(['email' => 'joana@exemplo.com', 'status' => 'NEW']);

        $this->putJson("/api/leads/{$lead->id}", ['email' => 'joana@exemplo.com', 'name' => 'Joana Silva'])
            ->assertStatus(200);
    }

    public function test_update_rejects_email_of_another_lead()
    {
        Lead::factory()->create(['email' => 'outro@exemplo.com']);
        $lead = Lead::factory()->create(['status' => 'NEW']);

        $this->putJson("/api/leads/{$lead->id}", ['email' => 'outro@exemplo.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    // Origem, limites e formato da resposta

    public function test_update_requires_valid_source()
    {
        $this->fakeSources();
        $lead = Lead::factory()->create(['status' => 'NEW', 'source' => 'WEBSITE']);

        $this->putJson("/api/leads/{$lead->id}", ['source' => 'TELEGRAM'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('source');
    }

    public function test_update_allows_keeping_current_source_not_in_crm_list()
    {
        $this->fakeSources();
        $lead = Lead::factory()->create(['status' => 'NEW', 'source' => 'FACEBOOK']);

        $this->putJson("/api/leads/{$lead->id}", ['source' => 'FACEBOOK', 'notes' => 'ok'])
            ->assertStatus(200);
    }

    public function test_update_rejects_phone_longer_than_20_chars()
    {
        $lead = Lead::factory()->create(['status' => 'NEW']);

        $this->putJson("/api/leads/{$lead->id}", ['phone' => str_repeat('9', 21)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    public function test_update_returns_404_when_lead_does_not_exist()
    {
        $this->putJson('/api/leads/99999', ['notes' => 'ok'])
            ->assertStatus(404)
            ->assertJson(['message' => 'Lead não encontrado']);
    }

    public function test_update_returns_lead_resource_without_internal_fields()
    {
        $lead = Lead::factory()->create(['status' => 'NEW']);

        $this->putJson("/api/leads/{$lead->id}", ['notes' => 'ok'])
            ->assertStatus(200)
            ->assertJsonPath('data.notes', 'ok')
            ->assertJsonMissingPath('data.raw_payload');
    }

    public function test_store_returns_lead_resource()
    {
        $this->fakeSources();

        $this->postJson('/api/leads', [
            'name'   => 'Paula Reis',
            'email'  => 'paula.reis@exemplo.com',
            'source' => 'WEBSITE',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.email', 'paula.reis@exemplo.com')
            ->assertJsonMissingPath('data.raw_payload');
    }

    public function test_sync_imports_all_pages_from_crm()
    {
        $lead = fn($id) => [
            'id' => $id,
            'name' => "Lead {$id}",
            'email' => "lead{$id}@exemplo.com",
            'phone' => null,
            'company' => null,
            'source' => 'WEBSITE',
            'status' => 'NEW',
            'notes' => null,
            'created_at' => now()->toDateTimeString(),
        ];

        Http::fake([
            '*/leads*' => Http::sequence()
                ->push(['data' => [$lead(1), $lead(2)], 'meta' => ['current_page' => 1, 'last_page' => 2]])
                ->push(['data' => [$lead(3)], 'meta' => ['current_page' => 2, 'last_page' => 2]]),
        ]);

        $this->artisan('leads:sync')->assertExitCode(0);

        $this->assertDatabaseCount('leads', 3);
        $this->assertDatabaseHas('leads', ['external_id' => 3]);
    }

    public function test_sync_logs_error_when_crm_is_unavailable()
    {
        Log::spy();
        Http::fake(['*' => Http::response(['error' => 'internal_error'], 500)]);

        $this->artisan('leads:sync')
            ->expectsOutputToContain('CRM indisponível')
            ->assertExitCode(0);

        Log::shouldHaveReceived('error')->once();
    }

    public function test_validation_error_returns_json_without_accept_header()
    {
        $this->fakeSources();
        $response = $this->post('/api/leads', [], ['Accept' => '*/*']);

        $response->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);
    }

    public function test_update_validation_error_returns_json_without_accept_header()
    {
        $lead = Lead::factory()->create();

        $response = $this->put("/api/leads/{$lead->id}", ['email' => 'invalido'], ['Accept' => '*/*']);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }
}
