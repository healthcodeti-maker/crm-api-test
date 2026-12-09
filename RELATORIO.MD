# Relatório de análise — LeadCRM API

 # | Problema | Risco | Status |
|---|---|---|---|
| 2 | Escrita liberada sem API Key quando `APP_API_KEY` não estava configurada | 🔴 Crítico | Corrigido |
| 3 | POST e PUT gravavam campos internos (`external_id`, `raw_payload`, `synced_at`) | 🔴 Crítico | Corrigido |
| 7 | Sync importava só 100 de 137 leads, e uma falha do CRM passava em silêncio | 🔴 Crítico | Corrigido |
| 4 | Busca combinada com filtro ignorava o `status` e a `source` | 🟠 Alto | Corrigido |
| 5 | Lead finalizado não podia ser editado, e reenviar o próprio e-mail dava 422 | 🟠 Alto | Corrigido |
| 6 | PUT aceitava origem inválida e respondia em formato diferente do GET | 🟠 Alto | Corrigido |
| 8 | Erro de validação sem `Accept: application/json` virava redirect (405 no Swagger) | 🟡 Médio | Corrigido |
| 1 | API sem documentação de requisições e respostas | 🟢 Baixo | Swagger adicionado |

# 1. Swagger

## Problema
A API não tinha documentação de requisições, respostas e erros. Existia só a tabela de rotas do README.

## Local
Projeto inteiro: não havia especificação OpenAPI.

## Impacto
- Todos os endpoints ficam numa página só, com os campos de cada um e os erros que podem voltar.
- Dá para testar a API direto no navegador, inclusive as rotas que pedem `X-Api-Key`.
- O `api-docs.json` gerado pode ser importado no Postman, sem precisar montar as requisições à mão.
- Quando a API mudar, quem a consome tem onde conferir o que mudou.

## Risco
🟢 Baixo. A alteração só adiciona documentação e não muda o comportamento da API.

## Recomendação
Gerar a documentação OpenAPI com o L5-Swagger.

## Justificativa
É o pacote padrão para isso no Laravel. Ele permite testar a API pelo navegador, inclusive as rotas que exigem `X-Api-Key`.

## Alteração implementada
- Instalado o `darkaonline/l5-swagger` 8.6.5. A versão 12 exige PHP 8.3.
- Criado o `app/OpenApi/LeadApiDoc.php`, que documenta os 5 endpoints de `/api/leads` e a autenticação por `X-Api-Key`.
- Publicado o `config/l5-swagger.php`.
- Gerado o `storage/api-docs/api-docs.json`.

Acesso: `http://localhost:8000/api/documentation`

Commit: `[swagger] - adiciona swagger ao projeto`

## Testes
- `php artisan l5-swagger:generate` roda sem erro.
- `/api/documentation` e `/docs?api-docs.json` respondem 200.

## Observações
- Coloquei as anotações num arquivo separado para não misturar documentação com o código do controller.
- A documentação reflete a API como ela está hoje. Quando a API mudar, atualize o arquivo e rode `php artisan l5-swagger:generate`.
- Em produção, vale proteger ou desativar a rota `/api/documentation`.

# 2. API Key liberada sem configuração

## Problema
O middleware comparava a chave com `!=`. Com `APP_API_KEY` vazia, que é o padrão do `.env.example`, uma requisição sem o header passava, porque `null != null` retorna `false`.

## Local
`app/Http/Middleware/CheckApiKey.php`

## Impacto
Se a chave não fosse configurada em produção por algum motivo, qualquer usuário poderia criar, alterar e apagar leads.

## Risco
🔴 Crítico.

## Recomendação
Se não houver chave configurada, bloquear todas as escritas, e comparar a chave com `hash_equals`.

## Justificativa
Esquecer uma configuração não pode abrir a API para escrita. O hash_equals faz a comparação exata, sem a conversão de tipos do !=, e sempre leva o mesmo tempo para responder, acertando ou errando a chave. Assim, ninguém consegue adivinhar a chave pelo tempo de resposta.

## Alteração implementada
```php
$expectedApiKey = (string) config('app.api_key');
$givenApiKey = (string) $request->header('X-Api-Key');

if ($expectedApiKey === '' || ! hash_equals($expectedApiKey, $givenApiKey)) {
    return response()->json(['message' => 'Unauthorized'], 401);
}
```
O `(string)` é necessário porque o header ausente vem como `null`, e o `hash_equals` só aceita string. Sem ele, a requisição sem header dava erro 500.

Commit: `[fix-auth] - bloqueia escrita quando APP_API_KEY não está configurada`
## Testes
Testado pelo Swagger com `PUT /api/leads/{id}`:

| Cenário | Antes | Depois |
|---|---|---|
| `APP_API_KEY` vazia, sem header | 200 ❌ | 401 ✅ |
| Chave configurada, sem header | 401 | 401 ✅ |
| Chave errada | 401 | 401 ✅ |
| Chave certa | 200 | 200 ✅ |

## Observações
As rotas GET continuam públicas e expõem dados dos leads. Não alterei porque o README as documenta como informações abertas e exigir a chave poderia quebrar o dashboard que consome. A solução depende de quem consome essas rotas: se for um backend, basta exigir a chave; se for o navegador, a chave ficaria exposta, e o caminho seria tokens por usuário (Sanctum). Um ponto para alinhar com o time.

# 3. API permitia alterar campos internos do lead

## Problema
A função `store` e a `update` no `LeadController` gravavam `$request->all()` num model com `$guarded = []`. Qualquer campo enviado era salvo, inclusive os que não passam pela validação: `external_id`, `raw_payload`, `synced_at`, `created_at`.

## Local
- `app/Models/Lead.php`
- `app/Http/Controllers/LeadController.php` (`store` e `update`)
- `app/Console/Commands/SyncLeads.php`

## Impacto
Um PUT com o `external_id` de outro lead poderia fazer o sync seguinte sobrescrever o lead errado. Também era possível alterar datas e o payload original do CRM.

## Risco
🔴 Crítico.

## Recomendação
Gravar apenas os dados validados e restringir os campos editáveis no model.

## Justificativa
O `validated()` garante que só entra o que foi validado. O `$fillable` é uma segunda camada: se alguém voltar a usar `all()` ou criar uma coluna nova, o model continua bloqueando o que não foi liberado.

## Alteração implementada
- `Lead.php`: `$guarded = []` substituído por `$fillable` com os campos editáveis (`name`, `email`, `phone`, `company`, `status`, `source`, `notes`).
- `store`: `Lead::create($request->validated())`.
- `update`: `$data = $request->validate([...])` e `$lead->update($data)`.
- `SyncLeads`: `fill` trocado por `forceFill`, com `external_id` incluído.

Commit: `[fix-leads]: impede atribuicao em massa de campos nao validados`

## Testes
Testado pelo Swagger com `PUT /api/leads/{id}`:

| Cenário | Antes | Depois |
|---|---|---|
| Envio de `external_id` e `created_at` | gravava os dois ❌ | ignora os dois ✅ |
| Envio de `notes` | gravava | grava ✅ |

Automatizados (tests/Feature/LeadApiTest.php):
- test_write_without_api_key_returns_401
- test_write_with_wrong_api_key_returns_401
- test_write_is_denied_when_api_key_is_not_configured

## Observações
- O sync grava campos que não estão no `$fillable`. Com o `fill`, eles seriam descartados sem aviso, o `external_id` ficaria nulo e cada execução duplicaria os leads. O `forceFill` é seguro ali porque os dados vêm do CRM, não de quem chama a API.
- Um PUT com JSON inválido ou vazio responde 200 sem alterar nada. O ideal seria 400 ou 422.

# 4. Busca ignorava os filtros de status e origem

## Problema
Na listagem, o `search` usava `orWhere` sem agrupar. O SQL gerado era:
```sql
WHERE status = 'WON' AND name LIKE '%silva%' OR email LIKE '%silva%' OR company LIKE '%silva%'
```
Como o `AND` tem precede o `OR`, os filtros só valiam para o nome. `?status=WON&search=silva` trazia leads de qualquer status com "silva" no e-mail ou na empresa.

E o uso do `has()` estava considerando filtros vazios: `?status=` virava `status IS NULL` e a lista voltava vazia.

## Local
`app/Http/Controllers/LeadController.php` (`index`)

## Impacto
O README diz que os filtros podem ser combinados. Na prática o que estava ocorrendo é o dashboard mostrar resultados errados ao combinar busca com status ou origem.

## Risco
🟠 Alto.

## Recomendação
Agrupar as condições da busca entre parênteses e ignorar filtros vazios.

## Justificativa
Correção pequena e localizada, que não muda o formato da resposta.

## Alteração implementada
São duas correções, uma para cada bug:
- **Closure no `where`:** agrupa os `orWhere` da busca entre parênteses e corrige os filtros ignorados. O SQL passa a ser `WHERE status = ? AND (name LIKE ? OR email LIKE ? OR company LIKE ?)`.
- **`has()` trocado por `filled()`** nos três filtros: um filtro vazio passa a ser ignorado.

```php
if ($request->filled('search')) {
    $term = '%' . $request->search . '%';

    $query->where(function ($q) use ($term) {
        $q->where('name', 'like', $term)
            ->orWhere('email', 'like', $term)
            ->orWhere('company', 'like', $term);
    });
}
```

Commit: `[fix-search] - corrige busca que ignorava os filtros de status e origem`

## Testes
Manual, pelo Swagger. Criei três leads com "teste" em campos diferentes:

| Lead | Onde está "teste" | Status | Origem |
|---|---|---|---|
| Joana Teste | nome | WON | WEBSITE |
| Geraldo Lima | e-mail | LOST | INSTAGRAM |
| Maycon | empresa | NEW | WEBSITE |

| Busca | Antes | Depois |
|---|---|---|
| `status=WON&search=teste` | Joana, Geraldo e Maycon ❌ | só Joana ✅ |
| `source=INSTAGRAM&search=teste` | Geraldo e Maycon ❌ | só Geraldo ✅ |
| Sem nenhum filtro | todos os leads | todos os leads ✅ (`total` igual à soma do `summary`) |

Automatizados (`tests/Feature/LeadApiTest.php`):
- `test_can_search_leads`
- `test_search_respects_status_and_source_filters`
- `test_empty_filter_is_ignored`

## Observações
- O filtro continuava valendo quando o termo estava no nome. Só os resultados encontrados pelo e-mail ou pela empresa escapavam, por isso o bug passava despercebido em testes rápidos.
- O teste `test_can_search_leads` existente só verificava o status 200, por isso não pegou o bug. Ele foi ajustado para conferir também os resultados retornados.

# 5. Edição de lead bloqueada

## Problema
O `update` tinha duas regras:

- **Lead finalizado:** a checagem `$lead->status != $request->status` rodava mesmo quando o PUT não enviava `status`.
    Nesse caso `$request->status` é `null`, a comparação dá `true` e qualquer edição num lead WON ou LOST voltava 400 "Não é possível alterar o status de um lead finalizado", até para mudar só as `notes`.
- **E-mail:** a regra `unique` comparava o e-mail com todos os leads, inclusive o próprio. Um PUT que reenviava o e-mail atual do lead voltava 422 "The email has already been taken".

## Local
`app/Http/Controllers/LeadController.php`

## Impacto
Depois de fechar um lead, o time comercial não conseguia mais registrar notas nem corrigir telefone ou empresa caso houvesse mudança. Um formulário de edição que envia todos os campos,
o que é o comportamento comum de um front-end, falhava sempre por causa do e-mail.

## Risco
🟠 Alto.

## Recomendação
Bloquear só quando o status é enviado e é diferente do atual já que tem regra definida de status, e ignorar o próprio lead na regra de e-mail único.

## Justificativa
A regra de negócio é "lead finalizado não muda de status", porem um "lead finalizado não pode ser editado" é outra coisa. As duas correções mantêm as proteções originais e só removem os bloqueios indevidos.

## Alteração implementada
```php
use Illuminate\Validation\Rule;

'email' => ['sometimes', 'required', 'email', Rule::unique('leads', 'email')->ignore($lead->id)],

if ($request->filled('status') && $request->status !== $lead->status && $lead->isClosed()) {
```
- `ignore($lead->id)`: a checagem de duplicidade pula o próprio lead. O e-mail de outro lead continua bloqueado.
- `filled('status')`: o bloqueio só é avaliado quando o status é enviado. A troca de `!=` por `!==` evita a comparação com conversão de tipos.

Commit: `[fix-update] - permite editar lead finalizado e manter o próprio e-mail`

## Testes
Manual, pelo Insomnia, com `PUT /api/leads/{id}`:

| Cenário | Antes | Depois |
|---|---|---|
| Lead WON, envia só `notes` | 400 ❌ | 200 ✅ |
| Lead WON, envia `status: NEW` | 400 | 400 ✅ (regra mantida) |
| Reenvia o próprio e-mail | 422 ❌ | 200 ✅ |
| Envia o e-mail de outro lead | 422 | 422 ✅ (regra mantida) |

Automatizados (`tests/Feature/LeadApiTest.php`):
- `test_can_update_notes_of_closed_lead`
- `test_cannot_change_status_of_closed_lead`
- `test_update_allows_keeping_same_email`
- `test_update_rejects_email_of_another_lead`

## Observações
- O bug do lead finalizado apareceu antes, em: `test_update_ignores_internal_fields` falhava de forma intermitente quando a factory sorteava WON ou LOST.

# 6. PUT aceitava origem inválida e respondia diferente do GET

## Problema
Revisando o `update`, apareceram mais problemas:

- **Origem sem validação:** o PUT aceitava qualquer texto em `source` (`sometimes|string`), enquanto o POST valida contra as origens cadastradas no CRM (`Rule::in($sources)`). Um PUT com `{"source": "QUALQUER COISA"}` respondia 200.
- **Resposta em outro formato:** `update` e `store` devolviam o model cru (`response()->json($lead)`), enquanto o `show` usa `LeadResource`. A resposta vinha sem o envelope `data` e incluía `raw_payload` (o JSON original do CRM) e `synced_at`, porque o model não tem `$hidden`.
- **Limites diferentes:** `phone` e `company` tinham `max:20` e `max:255` no POST e nenhum limite no PUT.
- **404 diferente:** o `update` respondia `{"error": "Lead not found"}`, e o `show`, `{"message": "Lead não encontrado"}`.

## Local
`app/Http/Controllers/LeadController.php` (`update` e `store`)

## Impacto
Origens inexistentes poderiam entrar na base e sujar o filtro por origem e os relatórios de marketing. O front precisava tratar dois formatos de resposta para o mesmo recurso, e dados internos do sync apareciam para quem chamava a API. Pelo PUT entravam valores que o POST recusaria.

Com a correção, POST e PUT seguem as mesmas regras, e todas as rotas de lead respondem no mesmo formato, sem dados internos.

## Risco
🟠 Alto (origem). 🟡 Médio (formato e dados internos). 🟢 Baixo (limites e 404).

## Recomendação
Usar no PUT as mesmas regras do POST e devolver sempre o `LeadResource`.

## Justificativa
O mesmo recurso não pode ter regras diferentes conforme a rota que o grava. O `LeadResource` já existia e já era usado no `show`; bastou usá-lo nos outros métodos.

## Alteração implementada
```php
// Só consulta o CRM quando o PUT envia source
$sources = $request->has('source') ? (new CrmApiClient())->getSources() : [];

'phone'   => 'nullable|string|max:20',
'company' => 'nullable|string|max:255',
'source'  => ['sometimes', 'required', Rule::in(array_merge($sources, [$lead->source]))],

return new LeadResource($lead);                                    // update
return (new LeadResource($lead))->response()->setStatusCode(201); // store
```
- O CRM só é chamado quando o PUT envia `source`. Editar `notes` ou `status` continua funcionando com o CRM fora do ar.
- `array_merge(..., [$lead->source])` aceita a origem atual do lead, mesmo que o CRM a tenha desativado. Sem isso, um formulário que reenvia todos os campos travaria esses leads com status 422, o mesmo tipo de bug do e-mail.
- O 404 do `update` passou a usar a mesma mensagem do `show`.
- As respostas 200 e 201 do Swagger foram ajustadas para o envelope `data`.

Commit: `[fix-update] - valida origem no PUT e padroniza resposta com LeadResource`

## Testes
Manual, pelo Insomnia, com `Accept: application/json`:

| Cenário | Antes | Depois |
|---|---|---|
| PUT com `source` inexistente | 200 ❌ | 422 ✅ |
| PUT reenviando a origem atual, fora da lista do CRM | 200 | 200 ✅ |
| PUT com `phone` de 21 caracteres | 200 ❌ | 422 ✅ |
| PUT só com `notes` | model cru, com `raw_payload` ❌ | lead dentro de `data`, sem campos internos ✅ |
| PUT em id inexistente | 404 `{"error": "Lead not found"}` | 404 `{"message": "Lead não encontrado"}` ✅ |
| POST válido | 201, model cru ❌ | 201, lead dentro de `data` ✅ |

Automatizados (`tests/Feature/LeadApiTest.php`):
- `test_update_requires_valid_source`
- `test_update_allows_keeping_current_source_not_in_crm_list`
- `test_update_rejects_phone_longer_than_20_chars`
- `test_update_returns_404_when_lead_does_not_exist`
- `test_update_returns_lead_resource_without_internal_fields`
- `test_store_returns_lead_resource`

## Observações
- **Mudança de contrato:** a resposta do POST e do PUT agora vem dentro de `data`. O teste `test_store_ignores_internal_fields` quebrou por isso: lia `json('id')` e passou a ler `json('data.id')`. Quem consome a API (dashboard, automações) e lê o `id` na raiz vai quebrar do mesmo jeito. Como o GET já usava `data`, padronizar é o certo, mas geralmente é necessário avisar quem consome a api para se adequar antes de subir.

# 7. Sync importava só a primeira página do CRM

## Problema
O `CrmApiClient::getLeads()` fazia uma única chamada com `per_page=100` e ignorava o `meta.last_page` da resposta. O CRM tem 137 leads em 2 páginas, e o sync importava só os 100 da primeira.

Qualquer falha na chamada (token inválido, erro 500) fazia o método devolver `[]`. O comando mostrava "Leads recebidos: 0" e "Sincronização concluída.", terminava com exit 0 e não registrava nada em log. A chamada também não tinha timeout.

## Local
- `app/Services/CrmApiClient.php` (`getLeads`)
- `app/Console/Commands/SyncLeads.php`

## Impacto
O `leads:sync` roda de hora em hora (`Kernel.php`). A cada execução, 37 leads deixavam de ser importados, sem nenhum aviso, e o time comercial nunca via esses contatos. Se o token do CRM expirasse, o sync parava de importar e continuava reportando sucesso.

Com a correção, todos os leads do CRM chegam à base, e uma falha na integração aparece no terminal e no log dessa forma facilitando a descoberta de problemas na integração.

## Risco
🔴 Crítico. É perda de dados silenciosa, num processo automático.

## Recomendação
Buscar todas as páginas até `meta.last_page`, adicionar timeout e tornar a falha visível em log.

## Justificativa
A paginação é o que o próprio CRM informa na resposta. Lançar exceção na falha, em vez de devolver `[]`, impede que "o CRM falhou" seja confundido com "o CRM não tem leads".

Mantive o exit 0 quando o CRM está indisponível porque o teste `test_sync_command_does_not_fail_when_crm_is_unavailable` define esse comportamento, e pode ter sido uma decisão interna. A falha passou a ficar visível no terminal e no log, sem contrariar o teste.

## Alteração implementada
```php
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
```
- `fetchLeadsPage()` concentra a chamada HTTP, com `timeout(10)` e uma `RuntimeException` quando a resposta falha.
- O `if ($lastPage > 1)` evita um problema do PHP: `range(2, 1)` devolver `[2, 1]`, e o sync buscar páginas repetidas.
- Sem `meta` na resposta, o código assume uma página, como era antes.
O `try/catch` fica no `SyncLeads`, e não no client. O client só avisa que falhou; quem decide o que fazer é quem chama. O sync registra e encerra, e o POST e o PUT, no futuro, podem responder 503 com o mesmo client.

```php
try {
    $leads = $client->getLeads();
} catch (\Exception $e) {
    Log::error('leads:sync falhou ao buscar leads no CRM', ['erro' => $e->getMessage()]);
    $this->error('CRM indisponível: ' . $e->getMessage());

    return Command::SUCCESS;
}
```
Ao final, o comando informa e registra em log quantos leads foram criados e atualizados.

Commit: `[fix-sync] - importa todas as paginas do CRM e registra falhas em log`

## Testes
Manual, com a API real do CRM, numa base limpa (`migrate:fresh` e `leads:sync`):

| Cenário | Antes | Depois |
|---|---|---|
| CRM com 137 leads em 2 páginas | 100 importados, "concluída" ❌ | 137 importados ✅ |
| Segunda execução do sync | — | 0 criados, 137 atualizados, sem duplicar ✅ |
| CRM recusa a requisição (token inválido) | "Leads recebidos: 0", "concluída", sem log ❌ | "CRM indisponível" no terminal e `Log::error` ✅ |

O total de 137 vem do próprio CRM: `meta.total = 137` e `meta.last_page = 2`. A página 2 tem os 37 leads que não eram importados.

Automatizados (`tests/Feature/LeadApiTest.php`):
- `test_sync_imports_all_pages_from_crm`: antes da correção importava 2 de 3 leads
- `test_sync_logs_error_when_crm_is_unavailable`

## Observações
- **Exit code:** o correto seria retornar `FAILURE` quando o CRM falha, para que o agendador e o monitoramento percebam. Não mudei porque contraria um teste existente. Ponto para alinhar com o time.
- **Falha no meio da paginação:** se a página 2 falha, o sync inteiro é abortado e nada é gravado naquela execução. Como o sync faz upsert por `external_id` e não apaga leads, importar só o que chegou também seria seguro; escolhi abortar para manter a execução consistente e a falha explícita.
- **Quem é dono dos dados de cadastro (regra de negócio a alinhar):** a cada execução o sync regrava todos os leads importados com os dados do CRM (`name`, `email`, `phone`, `company`, `source`) e preserva só `status` e `notes`. O próprio código indica que essa é a intenção: o comentário no `SyncLeads` diz que, depois da importação, "status e observações ficam por conta do time comercial", e o `StoreLeadRequest` diz que as origens são cadastradas no CRM central. Ou seja, nos leads importados o CRM é a fonte da verdade do cadastro, e esta API fica encarregada do andamento comercial.

  O problema é que o PUT aceita editar esses campos num lead importado e responde 200, mas a alteração é desfeita em até 1 hora, no próximo sync. Quem usa a API acha que corrigiu o dado e não corrigiu. Leads criados direto pela API (sem `external_id`) não têm esse problema.

  Sugestão: no PUT, recusar com 422 a edição de campos de cadastro em leads com `external_id`, com uma mensagem orientando a alterar no CRM central. Não implementei porque é uma regra de negócio a confirmar com o time: bloquear sem confirmar pode quebrar algum fluxo usado hoje, como uma correção urgente de informação.
- **`updated_at` sem significado:** como o `synced_at` muda a cada execução, todo lead importado é regravado de hora em hora, e o `updated_at` deixa de indicar quando alguém realmente editou o lead. Melhoria simples a ser aplicada: só salvar quando algum dado vindo do CRM mudou, sem contar o `synced_at`.
- **Leads removidos no CRM:** o sync só cria e atualiza, nunca remove. Um lead apagado no CRM continua na base local. Também é ponto para alinhar com o time.
- **503 no POST e no PUT:** o `getSources()` continua sem timeout e sem tratamento de falha. Fica como melhoria: aplicar o mesmo padrão e responder 503 "CRM indisponível".

# 8. Erro de validação virava redirect em vez de retornar JSON

## Problema
Quando a requisição chega sem `Accept: application/json`, o Laravel trata o erro de validação como se fosse um formulário HTML. Em vez de responder 422 com os erros em JSON, ele faz um redirect 302 para a página anterior.

Pelo Swagger isso aparece como 405: o Swagger manda `Accept: */*`, recebe o 302 de volta para `/api/documentation`, e o navegador repete o PUT nessa rota, que só aceita GET.

## Local
- `app/Http/Kernel.php` (grupo de middleware `api`)

## Impacto
- Quem testa pelo Swagger, pelo Insomnia ou pelo curl sem esse header vê um 405 ou um 302 sem nenhuma mensagem e acha que a API está quebrada.
- O cliente não recebe o campo `errors`, então não sabe o que corrigir.

## Risco
🟡 Médio. Os dados não correm risco, mas qualquer erro de validação fica ilegível para quem não manda o header. Isso inclui o Swagger, que é a documentação entregue junto com a API.

## Recomendação
Rota de API sempre responde JSON, independente do header que o cliente mandar.

## Justificativa
O README pede `Accept: application/json`, mas uma API não deveria depender do cliente lembrar disso. O próprio Swagger do projeto que adicionei não manda esse header.

Os testes automatizados não pegavam o problema porque todos usam `postJson` e `putJson`, que já enviam o header. Por isso a suíte passava e o erro só aparecia no uso real.

## Alteração implementada
Criei o middleware `app/Http/Middleware/ForceJsonResponse.php`:

```php
public function handle(Request $request, Closure $next)
{
    $request->headers->set('Accept', 'application/json');

    return $next($request);
}
```

E registrei como primeiro item do grupo `api` em `app/Http/Kernel.php`:

```php
'api' => [
    \App\Http\Middleware\ForceJsonResponse::class,
    // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
    'throttle:api',
    \Illuminate\Routing\Middleware\SubstituteBindings::class,
],
```

O middleware vale para todas as rotas `/api/*`. O `/api/documentation` do Swagger fica no grupo `web` e não é afetado.

Commit: `[fix-json] - força resposta JSON nas rotas da API`

## Testes
Manual, com curl e pelo Swagger, num PUT com e-mail inválido e `Accept: */*`:

| Cenário | Antes | Depois |
|---|---|---|
| curl com `Accept: */*` | 302 redirect ❌ | 422 com `message` e `errors` ✅ |
| Swagger | 405 ❌ | 422 com `message` e `errors` ✅ |

Automatizados (`tests/Feature/LeadApiTest.php`), usando `post` e `put` sem `Json` de propósito:
- `test_validation_error_returns_json_without_accept_header` (POST)
- `test_update_validation_error_returns_json_without_accept_header` (PUT)

## Observações
- O teste deste item simula o CRM com `fakeSources()`, porque o foco aqui é o formato da resposta. A queda do CRM fica como item 1 de "O que eu faria com mais tempo".

---

# O que eu faria com mais tempo

Em ordem de prioridade:

1. **Tratar a queda do CRM no POST e no PUT.** O `getSources()` não tem timeout e não confere se o CRM respondeu com erro.
   - Se o CRM devolve erro, a lista de origens volta vazia e qualquer origem é recusada: o usuário recebe 422 "origem inválida", quando o problema é o CRM.
   - Se o CRM nem responde, o POST quebra com 500 e expõe a exceção do Guzzle.
   - Aplicaria o mesmo padrão do sync (timeout e exceção no client) e responderia 503 "CRM indisponível".

2. **Padronizar os erros no `Handler`.** Hoje cada endpoint responde de um jeito: o PUT devolve `{"message": "Lead não encontrado"}` e o DELETE, que usa `findOrFail`, devolve o 404 padrão do Laravel, em inglês. Centralizar no `Handler` deixa todos os erros no mesmo formato.

3. **Paginar o `GET /leads`.** Hoje ele usa `->get()` e devolve a base inteira. Com 137 leads ainda funciona, mas a base só cresce a cada sync. Depende da dúvida 2, porque paginar muda o formato da resposta.

4. **Gravar no sync só quando algo mudou.** Hoje todo lead importado é regravado de hora em hora e o `updated_at` perde o sentido.

5. **Evoluir a autenticação.**:
   - registrar um aviso quando a `APP_API_KEY` não está configurada;
   - aceitar mais de uma chave, para conseguir trocar a chave sem derrubar ninguém;
   - mais pra frente se fizer sentido a regra do negócio, um token por consumidor com Sanctum, que já está instalado no projeto.

6. **Criar o `UpdateLeadRequest`.** O `store` valida num Form Request e o `update` valida dentro do controller. Mover para um Form Request deixa os dois iguais. Só por questão de organização.

---

# Dúvidas para o time

1. **Nos leads que vêm do CRM, quem é dono do cadastro?** Se for o CRM, o PUT deveria recusar a edição de nome, e-mail, telefone, empresa e origem, porque o sync desfaz a alteração em até 1 hora. Isso entra na questão que está apontado em outras seções do que faria mais sentido.

2. **Quem consome os GETs hoje?** Disso dependem duas decisões: exigir a API Key nas rotas GET, e paginar o `GET /leads`, o que muda o formato da resposta.

3. **Alguém lê o `id` na raiz da resposta do POST ou do PUT?** Agora a resposta vem dentro de `data`. Se alguém lê na raiz, é preciso avisar antes de subir.

4. **Lead apagado no CRM deve sumir daqui?** Hoje ele continua na base local. As opções são apagar, marcar como inativo ou manter. Esse é um ponto a ser levantado com o time.

5. **Como o time fica sabendo hoje quando um comando agendado falha?** Quando o CRM cai, o sync grava `Log::error` e termina com exit code 0, como exige o teste original `test_sync_command_does_not_fail_when_crm_is_unavailable`. Para o agendador, a execução deu certo. A forma de avisar depende do que já existe:
   - se alguém já monitora o `laravel.log`, o `Log::error` já chega e não precisa mudar nada agora;
   - se o aviso depende do agendador, o comando precisa retornar `FAILURE` para usar `->onFailure()` no `Kernel.php` e mandar e-mail ou Slack, e o teste original precisa mudar.
6. **O e-mail do lead deve ser único?** A API exige e-mail único no POST e no PUT, mas o CRM não segue essa regra: entre os 137 leads importados, 3 e-mails aparecem mais de uma vez. Se o e-mail não precisa ser único, a validação `unique` da API está errada e impede cadastros legítimos. Se precisa, os dados do CRM têm duplicatas para limpar.

OBS: Foi utilizado ferramenta de IA como apoio para levantar hipóteses na leitura do código e revisão de texto.
