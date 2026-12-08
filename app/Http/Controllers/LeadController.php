<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Services\CrmApiClient;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    #[OA\Get(
        path: '/leads',
        summary: 'Lista leads',
        tags: ['Leads'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(ref: '#/components/schemas/LeadStatus')),
            new OA\Parameter(name: 'source', in: 'query', required: false, schema: new OA\Schema(ref: '#/components/schemas/LeadSource')),
            new OA\Parameter(name: 'search', in: 'query', required: false, description: 'Busca por nome, e-mail ou empresa', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lista de leads com total e resumo por status',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Lead')),
                    new OA\Property(property: 'total', type: 'integer', example: 1),
                    new OA\Property(
                        property: 'summary',
                        type: 'object',
                        example: ['NEW' => 1, 'CONTACTED' => 0, 'QUALIFIED' => 0, 'PROPOSAL' => 0, 'WON' => 0, 'LOST' => 0],
                        additionalProperties: new OA\AdditionalProperties(type: 'integer'),
                    ),
                ]),
            ),
        ],
    )]
    public function index(Request $request)
    {
        $query = Lead::query();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }

        if ($request->filled('search')) {
            $term = '%' . $request->search . '%';
            $query->where(
                function ($q) use ($term) {
                    $q->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('company', 'like', $term);
                }
            );
        }

        $leads = $query->orderBy('created_at', 'desc')->get();

        $summary = [];
        foreach (Lead::STATUSES as $status) {
            $summary[$status] = Lead::where('status', $status)->count();
        }

        return response()->json([
            'data' => $leads,
            'total' => $leads->count(),
            'summary' => $summary,
        ]);
    }

    #[OA\Get(
        path: '/leads/{id}',
        summary: 'Detalha um lead',
        tags: ['Leads'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lead encontrado',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Lead')]),
            ),
            new OA\Response(response: 404, description: 'Lead não encontrado', content: new OA\JsonContent(ref: '#/components/schemas/Message')),
        ],
    )]
    public function show($id)
    {
        $lead = Lead::find($id);

        if (!$lead) {
            return response()->json(['message' => 'Lead não encontrado'], 404);
        }

        return new LeadResource($lead);
    }

    #[OA\Post(
        path: '/leads',
        summary: 'Cria um lead',
        security: [['ApiKey' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'source'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Maria Souza'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'maria.souza@example.com'),
                    new OA\Property(property: 'phone', type: 'string', nullable: true, example: '(11) 91234-5678'),
                    new OA\Property(property: 'company', type: 'string', nullable: true, example: 'Padaria Exemplo'),
                    new OA\Property(property: 'source', ref: '#/components/schemas/LeadSource'),
                    new OA\Property(property: 'status', ref: '#/components/schemas/LeadStatus'),
                    new OA\Property(property: 'notes', type: 'string', nullable: true, example: 'Pediu orçamento'),
                ],
            ),
        ),
        tags: ['Leads'],
        responses: [
            new OA\Response(response: 201, description: 'Lead criado', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Lead')])),
            new OA\Response(response: 401, description: 'X-Api-Key ausente ou inválida', content: new OA\JsonContent(ref: '#/components/schemas/Message')),
            new OA\Response(response: 422, description: 'Dados inválidos', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ],
    )]
    public function store(StoreLeadRequest $request)
    {
        $lead = Lead::create($request->validated());

        return (new LeadResource($lead))->response()->setStatusCode(201);
    }

    #[OA\Put(
        path: '/leads/{id}',
        summary: 'Atualiza um lead',
        security: [['ApiKey' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Maria Souza'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'maria.souza@example.com'),
                    new OA\Property(property: 'phone', type: 'string', nullable: true, example: '(11) 91234-5678'),
                    new OA\Property(property: 'company', type: 'string', nullable: true, example: 'Padaria Exemplo'),
                    new OA\Property(property: 'source', ref: '#/components/schemas/LeadSource'),
                    new OA\Property(property: 'status', ref: '#/components/schemas/LeadStatus'),
                    new OA\Property(property: 'notes', type: 'string', nullable: true, example: 'Pediu orçamento'),
                ],
            ),
        ),
        tags: ['Leads'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Lead atualizado', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Lead')])),
            new OA\Response(response: 400, description: 'Lead finalizado (WON/LOST) não pode mudar de status', content: new OA\JsonContent(ref: '#/components/schemas/Message')),
            new OA\Response(response: 401, description: 'X-Api-Key ausente ou inválida', content: new OA\JsonContent(ref: '#/components/schemas/Message')),
            new OA\Response(response: 404, description: 'Lead não encontrado', content: new OA\JsonContent(ref: '#/components/schemas/Message')),
            new OA\Response(response: 422, description: 'Dados inválidos', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ],
    )]
    public function update(Request $request, $id)
    {
        $lead = Lead::find($id);

        if (!$lead) {
            return response()->json(['message' => 'Lead não encontrado'], 404);
        }
        // Só consulta o CRM quando o PUT envia source
        $sources = $request->has('source') ? (new CrmApiClient())->getSources() : [];

        $data = $request->validate([
            'name'    => 'sometimes|required|string|max:255',
            'email'   => ['sometimes', 'required', 'email', Rule::unique('leads', 'email')->ignore($lead->id)],
            'phone'   => 'nullable|string|max:20',
            'company' => 'nullable|string|max:255',
            'source'  => ['sometimes', 'required', Rule::in(array_merge($sources, [$lead->source]))],
            'status'  => 'sometimes|in:' . implode(',', Lead::STATUSES),
            'notes'   => 'nullable|string',
        ]);

        // Leads ganhos ou perdidos não podem mais mudar de status
        if ($request->filled('status') && $request->status !== $lead->status && $lead->isClosed()) {
            return response()->json(['message' => 'Não é possível alterar o status de um lead finalizado'], 400);
        }

        $lead->update($data);

        return new LeadResource($lead);
    }

    #[OA\Delete(
        path: '/leads/{id}',
        summary: 'Remove um lead',
        security: [['ApiKey' => []]],
        tags: ['Leads'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Lead removido', content: new OA\JsonContent(ref: '#/components/schemas/Message')),
            new OA\Response(response: 401, description: 'X-Api-Key ausente ou inválida', content: new OA\JsonContent(ref: '#/components/schemas/Message')),
            new OA\Response(response: 404, description: 'Lead não encontrado'),
        ],
    )]
    public function destroy($id)
    {
        $lead = Lead::findOrFail($id);
        $lead->delete();

        return response()->json(['message' => 'Lead removido com sucesso']);
    }
}
