<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\CrmApiClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncLeads extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'leads:sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Importa e atualiza os leads a partir da API do CRM';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $client = new CrmApiClient();

        try {
            $leads = $client->getLeads();
        } catch (\Exception $e) {
            Log::error('leads:sync falhou ao buscar leads no CRM', ['erro' => $e->getMessage()]);
            $this->error('CRM indisponível: ' . $e->getMessage());
            return Command::SUCCESS;
        }

        $this->info('Leads recebidos: ' . count($leads));
        $created = 0;
        $updated = 0;
        foreach ($leads as $item) {
            $lead = Lead::firstOrNew(['external_id' => $item['id']]);

            $lead->forceFill(
                [
                    'external_id' => $item['id'],
                    'name'        => $item['name'],
                    'email'       => $item['email'],
                    'phone'       => $item['phone'],
                    'company'     => $item['company'],
                    'source'      => $item['source'],
                    'created_at'  => $item['created_at'],
                    'raw_payload' => json_encode($item),
                    'synced_at'   => now(),
                ]
            );

            // Depois da importação, status e observações ficam por conta do time comercial
            if (! $lead->exists) {
                $lead->status = $item['status'];
                $lead->notes  = $item['notes'];
            }

            $lead->exists ? $updated++ : $created++;
            $lead->save();
        }

        $this->info("Sincronização concluída: {$created} criados, {$updated} atualizados.");
        Log::info('leads:sync concluído', [
            'recebidos'   => count($leads),
            'criados'     => $created,
            'atualizados' => $updated,
        ]);

        return Command::SUCCESS;
    }
}
