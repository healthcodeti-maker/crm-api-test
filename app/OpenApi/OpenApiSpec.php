<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Definições globais da documentação OpenAPI (Swagger).
 *
 * Os endpoints são documentados com atributos diretamente nos controllers.
 * Para regenerar o JSON: php artisan l5-swagger:generate
 */
#[OA\Info(
    version: '1.0.0',
    title: 'LeadCRM API',
    description: 'API interna do CRM de leads comerciais. Envie sempre o header `Accept: application/json`.',
)]
#[OA\Server(url: '/api', description: 'Servidor atual')]
#[OA\SecurityScheme(
    securityScheme: 'ApiKey',
    type: 'apiKey',
    in: 'header',
    name: 'X-Api-Key',
    description: 'Chave exigida nas rotas de escrita (valor de APP_API_KEY).',
)]
#[OA\Tag(name: 'Leads', description: 'Gerenciamento de leads')]
#[OA\Schema(
    schema: 'Lead',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'external_id', type: 'integer', nullable: true, example: 42),
        new OA\Property(property: 'name', type: 'string', example: 'Maria Souza'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'maria.souza@example.com'),
        new OA\Property(property: 'phone', type: 'string', nullable: true, example: '11912345678'),
        new OA\Property(property: 'company', type: 'string', nullable: true, example: 'Padaria Exemplo'),
        new OA\Property(property: 'source', type: 'string', example: 'INSTAGRAM'),
        new OA\Property(property: 'status', ref: '#/components/schemas/LeadStatus'),
        new OA\Property(property: 'notes', type: 'string', nullable: true, example: 'Pediu orçamento'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'LeadStatus',
    type: 'string',
    enum: ['NEW', 'CONTACTED', 'QUALIFIED', 'PROPOSAL', 'WON', 'LOST'],
    example: 'NEW',
)]
#[OA\Schema(
    schema: 'LeadSource',
    type: 'string',
    enum: ['WEBSITE', 'INSTAGRAM', 'FACEBOOK', 'WHATSAPP', 'REFERRAL', 'OTHER'],
    example: 'INSTAGRAM',
)]
#[OA\Schema(
    schema: 'Message',
    properties: [new OA\Property(property: 'message', type: 'string')],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ValidationError',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'The given data was invalid.'),
        new OA\Property(
            property: 'errors',
            type: 'object',
            example: ['email' => ['The email has already been taken.']],
            additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string')),
        ),
    ],
    type: 'object',
)]
class OpenApiSpec
{
}
