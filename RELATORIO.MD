# Relatório de análise — LeadCRM API

# 0. Swagger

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

Commit: `928681a089052e973c5d28b28298033e00c557e5`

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

Commit: `fix(auth): bloqueia escrita quando APP_API_KEY não está configurada` (`<hash>`)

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
