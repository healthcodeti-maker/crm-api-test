<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class CrmApiClient
{
    public function getLeads(): array
    {
        $first = $this->fetchLeadsPage(1);

        $leads = $first->json('data') ?? [];
        $lastPage = (int) $first->json('meta.last_page', 1);

        if ($lastPage > 1) {
            foreach (range(2, $lastPage) as $page) {
                $leads = array_merge($leads, $this->fetchLeadsPage($page)->json('data') ?? []);
            }
        }

        return $leads;
    }

    public function getSources(): array
    {
        $response = Http::withToken(config('services.crm_api.token'))
            ->acceptJson()
            ->get(config('services.crm_api.url') . '/sources');

        return collect($response->json('data'))->pluck('code')->all();
    }

    private function fetchLeadsPage(int $page)
    {
        $response = Http::withToken(config('services.crm_api.token'))
            ->acceptJson()
            ->timeout(10)
            ->get(config('services.crm_api.url') . '/leads', [
                'per_page' => 100,
                'page'     => $page,
            ]);

        if ($response->failed()) {
            throw new \RuntimeException("CRM respondeu {$response->status()} na página {$page}");
        }

        return $response;
    }
}
