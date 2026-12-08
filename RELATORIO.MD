# Relatório de análise — LeadCRM API

# Swagger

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
