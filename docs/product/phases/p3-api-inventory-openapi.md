# P3 — API Inventory / OpenAPI

[← Produto](../README.md) · [Roadmap](../roadmap.md) · [ADR-0014](../../architecture/decisions/ADR-0014-api-specification-versioning.md) · [ADR-0013](../../architecture/decisions/ADR-0013-abuse-limits-and-expensive-operations.md) · [P2.5](p2-5-platform-security-gate.md)

**Status:** concluída · **JUDGE:** concluído (2026-11-19) · **Fora da fase:** o catálogo visual (antigo P3-UI01) foi movido para o P13 em 2026-12-02

## Executive Summary

O P3 importa contratos OpenAPI e projeta deles o inventário de endpoints. O
T01 fixou o modelo e as decisões no
[ADR-0014](../../architecture/decisions/ADR-0014-api-specification-versioning.md):

- **Especificação por Application.** `ApiSpecification` é o contrato lógico
  ("API pública", "API de parceiros"); uma Application pode ter várias.
- **Versão imutável.** Cada import bem-sucedido vira uma
  `ApiSpecificationVersion` que o banco não deixa alterar nem apagar, nem
  por SQL direto. O original fica no PostgreSQL.
- **Sem `ApiImport`.** Com a importação síncrona, não existe estado
  intermediário; a recusa vai para a trilha de auditoria (T02/T04).
- **Rotas rasas.** Listar e criar ficam sob a Application; o resto parte
  da organização.
- **Abstraction Review do P2 aplicada.** A árvore ganhou um ponto único de
  lock de ancestrais, uma regra de slug e scopes de listagem, usados pelos
  três níveis do P2 e pela especificação.

## Escopo entregue

| Task | Entrega | Commits |
|---|---|---|
| T01 | ADR-0014 com as decisões do usuário; `ProjectTreeLock`, `Slug`, `Archivable` e `SearchableByName` (Abstraction Review do P2); tabelas `api_specifications` e `api_specification_versions` (FK composta, trigger de tenant, append-only, CHECKs); 6 permissions `api_specifications.*`; Policy, Actions, requests, resource e rotas da especificação | ver comandos do T01 |
| T02 | `OpenApiParser` para JSON e YAML, contrato `OpenApiDocument`, erro estruturado, validação de OpenAPI 3.0.x/3.1.x, estrutura mínima de `info`/`paths`/operações, referências locais sem rede, ciclos e limites do ADR-0014; `symfony/yaml` declarado como dependência direta | alterações do T02 |
| T03 | tabela `api_endpoints` (FK composta para a versão, append-only, CHECKs, identidade por método e template de path), `UNIQUE(organization_id, id)` na versão, model, relação e factory; parser recusa paths que só diferem no nome dos parâmetros | alterações do T03 |
| T04 | correção do "billion laughs" (alvo de `$ref` percorrido uma vez, teto de 500.000 nós, YAML até 512 KB); `POST .../versions` (import) e `GET .../versions[/{version}]`; `ImportApiSpecificationVersion` com lock por organização, idempotência, versão + endpoints + auditoria numa transação e diff no evento; recusa auditada; limiter `api-imports`; `LimitRequestBodySize` com parâmetro | alterações do T04 |
| T05 | `GET .../versions/{version}/endpoints`: inventário de uma versão, ordenado por path e método, filtro `method` e busca `search` em path e `operationId`, página fixa de 100 | alterações do T05 |
| T06 | JUDGE; FIND-039 e FIND-040 corrigidos; versões com ids reais na suíte de segurança da árvore; medição de ponta a ponta; ADR-0014 Accepted | alterações do T06 |
| T07 | `$ref` recursivo aceito; cadeia só de referências recusada; emenda ao ADR-0014 (2026-12-02) | alterações do T07 |
| T08 | JSON pointer montado só em erro; FIND-041 resolvido; FIND-042 e 043 abertos (2026-12-02) | alterações do T08 |
| T09 | path até 2.000 bytes e caractere NUL recusado; FIND-042 e 043 resolvidos; emendas aos ADR-0013 e 0014 (2026-12-02) | alterações do T09 |

O parser recebe bytes e formato já selecionado pelo `Content-Type`. A rota
HTTP, o limite antes da leitura do corpo, a autorização, a auditoria e a
persistência da versão entram no T04. O T02 não publica endpoint de import.
Os erros carregam motivo estável, JSON pointer e mensagem própria; o texto
original do parser e o conteúdo do cliente não são expostos.

O T02 usa o parser Symfony YAML já instalado, com flags padrão (sem objetos
PHP ou tags customizadas), em vez de adicionar uma biblioteca OpenAPI. A
validação nesta fase cobre o contrato necessário ao inventário; ela não
promete validar todas as extensões semânticas da especificação OpenAPI.
Referências de Path Item locais são resolvidas para projetar operações.
Verificações do T02: 17 testes focados (59 assertions), suíte completa com
791 testes (4.118 assertions), `composer lint`, `composer analyse` e
`git diff --check` aprovados em 19/11/2026.

### T03 — ApiEndpoint

O card pedia o inventário "por Environment". O ADR-0014 já tinha decidido
outra coisa (decisões 6 e 7): o inventário é uma **projeção da versão**, e
o Environment só se liga a uma versão no P4, pelo assessment. O T03 segue o
ADR.

- **`api_endpoints`**: uma linha por operação (método × path) de uma
  versão, com `path` como escrito, `operation_id` e `summary`. Sem
  timestamps; nasce com a versão.
- **Tenant**: FK composta `(organization_id, api_specification_version_id)`.
  O `UNIQUE(organization_id, id)` da versão, adiado no T01, entrou agora.
- **Append-only**: a projeção de uma versão imutável também é imutável; o
  trigger reutiliza `napi_prevent_row_mutation()`.
- **Identidade determinística**: índice único por expressão em
  `(versão, método, path com os nomes de parâmetro trocados por {})`. A
  OpenAPI trata `/orders/{id}` e `/orders/{orderId}` como o mesmo path. O
  parser passou a recusar os dois no mesmo documento com 422 (`malformed`,
  pointer do segundo path), para o import do T04 nunca chegar ao índice com
  um 500. Entre versões, a mesma chave permite comparar inventários no T04.
- Model `ApiEndpoint`, relação `ApiSpecificationVersion::endpoints()` e
  factory. Quem grava é o import do T04, na mesma transação da versão
  (decisão 18); o T03 não publica rota.

Verificações do T03: 10 testes novos, suíte completa com 801 testes (4.148
assertions), `composer lint` e `composer analyse` aprovados em 19/11/2026.

### T04 — Importação idempotente

**Antes do import, a correção do parser.** O ADR-0014 pedia medir o
"billion laughs" no T02. A medição mostrou que a leitura do YAML é rápida e
que a explosão está na travessia: cada `$ref` percorria o alvo de novo, e
cada alias YAML é uma cópia da subárvore.

| Entrada | Antes | Depois |
|---|---|---|
| YAML de 420 bytes com aliases em 6 níveis | aceito em 8,8 s | recusado em 0,2 s (teto de nós) |
| YAML de 472 bytes, 7 níveis | mais de 60 s | recusado em 0,2 s |
| JSON de 400 KB, schema de 2.000 campos com 9.000 `$ref` | aceito em 27,5 s | aceito em 0,03 s |

Ainda na medição, o próprio `symfony/yaml` se mostrou lento em documentos
grandes (de 6 s a 9 s e cerca de 100 MB em 2 MB). Por decisão do usuário, o
YAML ficou limitado a 512 KB (pior caso medido de 2,7 s); o JSON segue em
2 MB (0,2 s). Os números estão no ADR-0014.

**O import** (`POST /organizations/{organization}/api-specifications/{apiSpecification}/versions`):

```text
auth:sanctum → throttle:authenticated → throttle:api-imports → binding
→ token.ability → organization.context → permission:api_specifications.import
→ LimitRequestBodySize:2097152 → Policy import → Content-Type (415)
→ ImportApiSpecificationVersion
```

- `Content-Type` `application/json`, `application/yaml`,
  `application/x-yaml` ou `text/yaml`; outro → 415. O corpo é lido bruto,
  nunca por `$request->json()` ou FormRequest, que decodificariam o
  documento fora dos limites do parser.
- **Lock por organização** (`Cache::lock`, 30 s, sem espera): o segundo
  import simultâneo recebe 409, sem auditoria.
- **Parse fora da transação**: nenhuma linha fica travada durante o trecho
  que gasta CPU. Recusa → 422 com motivo e JSON pointer, e
  `api_specification_import_rejected` com motivo, pointer (até 255
  caracteres), formato, tamanho e hash, nunca o conteúdo.
- **Transação**: lock da árvore (ADR-0012), especificação `FOR UPDATE`,
  ancestral ou especificação arquivada → 409; mesmo hash → a versão
  existente (200, sem auditoria); senão versão `n + 1`, endpoints e
  `api_specification_version_imported` com contagem e diff (adicionados e
  removidos, pela identidade do T03). Falha da trilha desfaz tudo.
- **Cotas** `api-imports`: 10 por hora por usuário e 30 por hora por
  organização, contando toda tentativa. A cota da organização só é gasta
  por quem pode importar nela (o throttle roda antes da permissão; sem isso,
  um estranho esgotaria a cota de outro tenant).
- **Corpo**: os grupos declaram `LimitRequestBodySize:65536`; a rota exclui
  exatamente esse nome e aplica 2 MB depois das cotas. O UTF-8 da rota fica
  com o parser (422 auditado).
- `GET .../versions` lista da mais nova para a mais antiga, com
  `endpoints_count`; `GET .../versions/{version}` só sob a própria
  especificação. O documento original nunca sai pela API.
- Os ponteiros de erro dentro de um alvo de `$ref` passaram a sair como
  JSON pointer (`/components/...`), como todos os outros; no T02 saíam com
  `#`.

Verificações do T04: 37 testes novos, suíte completa com 838 testes (4.423
assertions), `composer lint` e `composer analyse` aprovados em 19/11/2026.

### T05 — Consulta do inventário

`GET /organizations/{organization}/api-specifications/{apiSpecification}/versions/{version}/endpoints`,
com `api_specifications.view`. A versão só é encontrada sob a própria
especificação (scoped binding), e a especificação só sob a organização.

- Ordem estável: `path`, `method`, `id`.
- `method`: um dos oito métodos da OpenAPI, em qualquer caixa (`get` vira
  `GET`); outro valor → 422.
- `search` (até 100 caracteres): trecho do `path` ou do `operationId`, sem
  diferenciar maiúsculas; `%` e `_` valem literalmente, como no
  `SearchableByName`.
- **Página fixa de 100**, no envelope `data` + `meta` de todas as listagens.
  O resto da API pagina de 15 em 15, mas um contrato pode ter 2.000
  operações: com 15 seriam 134 requisições, acima do limite de 120 por
  minuto por usuário. Com 100, são 20. O cliente não escolhe o tamanho, como
  pede a regra de paginação fixa do ADR-0013.
- A especificação arquivada continua legível, como no resto da árvore.
- Sem rota de detalhe de endpoint: o item da listagem já traz todos os
  campos, e nada referencia um endpoint por id antes do P4/P5.

Verificações do T05: 12 testes novos, suíte completa com 850 testes (4.473
assertions), `composer lint` e `composer analyse` aprovados em 19/11/2026.

## Decisões fixadas na execução

| Decisão | Valor | Onde |
|---|---|---|
| Dono da especificação | Application | ADR-0014, item 1 |
| Rotas | criar e listar sob a Application; `show`, `update`, `archive` e `restore` em `/organizations/{organization}/api-specifications/{apiSpecification}` | item 8 |
| Limites de chamada | toda rota com `throttle:authenticated`; import com `api-imports` (30/h por organização e 10/h por usuário, contando toda tentativa) | itens 9 a 11 |
| Teto do documento | 2 MB (YAML 512 KB, medido no T04), depois de autenticação e cota | itens 11 e 13 |
| Cota da organização | gasta só por quem tem `api_specifications.import` nela | ajuste do item 10 (T04) |
| Nós visitados | 500.000; a travessia não segue o alvo do `$ref` (até o T06, uma vez por alvo) | Security Impact (T04) e emenda (T07) |
| Swagger 2.0 | fora do P3 | item 14 |
| Recusa de import | auditada como `api_specification_import_rejected`, sem conteúdo; sem coluna de status no `audit_logs` | item 20 |
| Permissões do member | todas menos `archive`; `import` separado de `update` | item 19 |
| `archive_own` | pelo criador do Project, como no P2; a especificação não guarda criador | item 1 |
| Envelope de paginação | mantido (`data` + `meta`): trocar por `Resource::collection($paginator)` acrescenta `links` e muda o contrato de quatro listagens | Abstraction Review do P2 |

## Tests e mutações

| Arquivo | Testes |
|---|---|
| `Feature/ApiInventory/ApiSpecificationTest.php` | 37 |
| `Feature/ApiInventory/ApiSpecificationIntegrityTest.php` | 16 |
| `Feature/ApiInventory/ApiEndpointIntegrityTest.php` | 9 (T03) |
| `Unit/Domain/ApiInventory/OpenApiParserTest.php` | 51 (21 até o T06, 13 no T07, 5 no T08, 12 no T09) |
| `Feature/ApiInventory/ApiSpecificationImportTest.php` | 53 (33 no T04, 15 no JUDGE, 5 no T09) |
| `Feature/ApiInventory/ApiEndpointTest.php` | 12 (T05) |
| `Feature/Security/RouteCoverageTest.php` | +1 (T04): o import aplica 2 MB depois de autenticação, permissão e cotas |
| `Feature/Projects/ProjectTreeLockTest.php` | 1 |
| `Feature/Security/ProjectTreeSecurityTest.php` (JUDGE) | a árvore ganhou uma versão real: as rotas de versão e de inventário recebem ids de verdade nos testes de não-membro; +1 import com especificação de outra organização, +2 versão e inventário misturados entre organizações, +3 ids malformados na versão |
| `Feature/Security/ProjectTreeSecurityTest.php` | especificação em todas as regras (auditoria, rollback, isolamento, papel, ids malformados, mass assignment) |
| `Feature/Security/RouteCoverageTest.php` | "never deletes" cobre `api-specifications` |
| `Unit/Domain/Tenancy/Enums/OrganizationRoleTest.php` | +6 linhas na matriz |

Mutações do T01, todas pegas:

| Mutação | Pega por |
|---|---|
| Lock sem conferir Application arquivada | ApiSpecification, Environment e árvore |
| Lock sem conferir Project arquivado | todas as camadas da árvore |
| `Slug` aceitando qualquer valor | requests de Project, Application, Environment e especificação |
| Filtro `archived` ignorado | listagens |
| Busca sem escapar curingas | listagem da especificação |
| `archive_own` sem conferir o criador | 403 do member |
| `view` sem conferir o tenant | Gate sem binding |
| `raw_document` serializado | integridade da versão |
| Member com `api_specifications.archive` | matriz de papéis e 403 |
| Update sem mudança auditado | "does not audit an update that changes nothing" |

Mutações do T03, todas pegas:

| Mutação | Pega por |
|---|---|
| Parser sem a checagem de template de path | "paths differing only in parameter names" |
| Índice de identidade pelo `path` literal | "identifies an endpoint by method and path template" |
| Sem o trigger append-only | "never updates or deletes an endpoint" |
| CHECK de método aceitando `CONNECT` e minúsculas | "rejects an endpoint with values outside its domain" |

Mutações do T04:

| Mutação | Resultado |
|---|---|
| Alvo de `$ref` percorrido a cada referência | pega: "does not multiply the nodes of a target by the references to it" (renomeado no T07) |
| Sem o teto de nós | pega: "rejects YAML aliases that expand into millions of nodes" |
| Sem o teto de 512 KB do YAML | pega: "limits YAML documents to 512 KB" |
| Cota da organização sem conferir a permissão | pega: o estranho esgota a cota |
| Sem a cota da organização | pega: "limits the organization to 30 attempts" |
| Sem idempotência | pega: o reimport vira 500 no UNIQUE |
| Recusa sem auditoria | pega: 6 casos de 422 e a cota |
| Sem o lock da organização | pega: "refuses a second concurrent import" |
| Sem conferir a especificação arquivada | pega |
| Rota com o limite de 64 KB | pega: o documento de 200 KB e o `RouteCoverageTest` |
| Diff pelo path literal | pega: renomear parâmetro conta como troca |
| Documento no `meta` da recusa | pega |
| Policy `import` conferindo `view` | **não pega**: hoje todo papel tem as duas chaves (catálogo fixo do ADR-0011). Vira testável com a matriz configurável |

Mutações do T05:

| Mutação | Resultado |
|---|---|
| Sem o filtro de método | pega |
| Busca sem escapar `%` e `_` | pega |
| Busca só no `path` | pega: a busca por `operationId` |
| Página de 15 | pega: o inventário de 2.000 operações em 20 páginas |
| Método sem normalizar a caixa | pega: `?method=delete` |
| Endpoints de todas as versões | pega: a outra versão da mesma especificação |
| Request sem chamar a Policy | **não pega pela HTTP**: o `permission:` e o scoped binding respondem 404 antes. A Policy é defesa em profundidade, e o tenant dela é testado direto pelo Gate desde o T01 |

## Engineering Gate

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Decisão |
|---|---|---|---|---|
| `ApiSpecification` | sim, contrato lógico com várias versões | não | — | criada |
| `ApiSpecificationVersion` | sim, o que o assessment aponta | não | append-only por trigger | criada |
| `ApiImport` | não com import síncrono | — | — | não criada (ADR-0014, item 4) |
| Arquivo em disco ou S3 | não | — | `text` com TOAST | não criado |
| Função `napi_prevent_row_mutation()` | sim | a dos `audit_logs` tem exceção para `SET NULL` | trigger | criada, genérica pelo `TG_TABLE_NAME` |
| `UNIQUE(organization_id, id)` na versão | sim no T03, alvo da FK dos endpoints | não | constraint | criado no T03 |
| `ApiEndpoint` | sim, o inventário que o P4 e o P5 referenciam | não | — | criado (T03), projeção da versão |
| Coluna `path_template` | não | — | índice único por expressão (`regexp_replace`) | não criada; a regra também está no parser, para dar 422 |
| Vínculo endpoint → Environment | não no P3 | — | — | não criado (ADR-0014, decisão 7); o card dizia "por Environment" |
| Timestamps no endpoint | não | `created_at` da versão | — | não criados |
| UNIQUE de `operationId` na versão | não | — | — | não criado: a identidade é método × path; contratos reais repetem `operationId` e o inventário não depende dele |
| Coluna de posição/ordem | não | — | `ORDER BY path, method` | não criada |
| `ImportApiSpecificationVersion` | sim, o caso de uso do import | não | — | criada (T04) |
| `ApiImport` com status | não: o import segue síncrono dentro do orçamento | — | — | não criado (ADR-0014, decisão 4) |
| Fila para o import | não: pior caso medido de 2,7 s (YAML de 512 KB) | — | — | não criada |
| `ApiImportInProgressException` | sim, 409 do lock | — | `ConflictHttpException` serviria, mas o domínio não lança exceções HTTP | criada |
| Middleware separado para 2 MB | não | `LimitRequestBodySize` | parâmetro de middleware | parâmetro; o grupo usa o nome com parâmetro |
| FormRequest do import | não: decodificaria o documento fora do parser | — | `Request::getContent()` | não criado |
| Tabela de diff | não: refazível pelas projeções imutáveis | — | — | contagens no `meta` do evento |
| `OpenApiParser::pathTemplate()` | sim, a mesma regra no parser e no diff | regex inline (T03) | — | extraída |
| Lib YAML em C (`ext-yaml`) | não agora | — | — | não adotada; o teto de 512 KB resolve sem dependência nova |
| `ApiEndpointController` + request + resource | sim, a consulta do T05 | não | — | criados |
| Rota de detalhe do endpoint | não: a listagem traz todos os campos | — | — | não criada |
| `per_page` escolhido pelo cliente | não | paginação fixa (ADR-0013) | — | não criado; página fixa de 100 só no inventário |
| `ApiEndpoint::METHODS` | sim, a validação do filtro | lista privada e minúscula no parser, CHECK no banco | — | criada no model, como as outras listas fechadas |
| Busca genérica por colunas | não nesta fase | `SearchableByName` (só `name`) | `whereLike` | scope local `pathOrOperationContains` (veja a Abstraction Review) |
| `ProjectTreeLock` | sim, 8 Actions repetiam a ordem de locks (P2) | cópias nas Actions | não | criado; Environment perdeu o parâmetro `$project` |
| `Slug` | sim, 8 requests repetiam a regex | regex inline | `regex:` | rule com a mesma mensagem; unicidade fica em cada request |
| `Archivable`, `SearchableByName` | sim, 3 controllers repetiam os filtros | `when()` inline | scopes locais | traits com scopes |
| Coluna `created_by` na especificação | não | criador do Project | — | não criada |
| Coluna `status` no `audit_logs` | não | resultado no nome da ação e no `meta` | — | não criada; P8 |
| Matriz de permissões configurável pelo owner | não neste P3 | catálogo fixo (ADR-0011) | — | não criada; card a decidir |

## JUDGE

O card pedia validar specs inválidas e grandes, duplicidade, isolamento,
idempotência e as decisões arquiteturais. Cada contestação foi atacada com
teste ou medição.

| Contestação | Evidência | Veredito |
|---|---|---|
| 1. Reimportar altera o que um assessment já viu (gate 1) | versão e endpoints append-only por trigger, mesmo por SQL direto; mesmo conteúdo devolve a versão existente; conteúdo novo vira `n + 1`; uma versão por especificação e por formato (`keeps versions per specification and per format`) | refutada |
| 2. Arquivo malformado expõe parser, filesystem ou rede (gate 2) | 422 com mensagem própria e JSON pointer, sem trecho do documento (marcador ausente da resposta e da trilha); `$ref` `https`, relativo, `file://` e `//host` recusados com `Http::preventStrayRequests()`; o `Domain/ApiInventory` não chama `file_get_contents`, `fopen`, `Http` nem `Storage` (busca no código) | refutada |
| 3. Tags PHP do YAML entram no sistema | `!php/const`, `!php/object` e `!php/enum` viravam `null` em silêncio: um documento com a tag fora de `openapi` era aceito | **confirmada → FIND-040, corrigido** com `Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE` |
| 4. Um campo longo derruba o import | título acima de 255, `info.version` acima de 100 e `openapi` com patch de 30 dígitos davam **500** no INSERT | **confirmada → FIND-039, corrigido** no parser (422); 255 caracteres acentuados passam |
| 5. Documento grande estoura o orçamento de 5 s | ponta a ponta, com gravação: JSON de 2 MB e 2.000 operações em 0,67 s; YAML de pior caso de 512 KB em 2,55 s; bomba de aliases recusada em 0,2 s | refutada (máquina de desenvolvimento) |
| 6. Anônimo ou alguém acima da cota faz o servidor tratar o corpo grande | `Content-Length` de 3 MB: anônimo → 401 e acima da cota → 429, nunca 413 | refutada |
| 7. Um estranho esgota a cota de outro tenant | 10 tentativas de fora não contam; 30 dos membros esgotam | refutada |
| 8. Versão ou inventário acessível de outra organização | ids reais de outra organização sob a própria URL, e o inverso, → 404; ids malformados → 404; não-membro, membership desativada e admin global → 404 em todas as rotas | refutada |
| 9. Endpoints duplicados no inventário | parser recusa templates equivalentes; índice único por expressão no banco | refutada |
| 10. A trilha guarda conteúdo do cliente | `meta` comparado campo a campo; marcador ausente; pointer limitado a 255 | refutada |
| 11. As recusas auditadas inflam a trilha | só 422 é auditado, limitado pelas cotas (10 por usuário e 30 por organização por hora) | refutada |
| 12. Imports simultâneos quebram a numeração | lock por organização (409), especificação `FOR UPDATE` e `UNIQUE(api_specification_id, number)` como última linha | refutada por desenho; sem teste paralelo real (como no P1 e no P2) |
| 13. O inventário cobre o que o roadmap pede | o roadmap fala em projetar parâmetros, schemes, bodies, responses e tags; o P3 projeta método, path, `operationId` e `summary` | **confirmada como desvio de escopo**: o original fica em cada versão e o resto pode ser projetado depois sem reimportar (decisão 6). Entra quando o P4 precisar |

Conferência da seção Security Impact do ADR-0014, item a item:

| Item | Teste |
|---|---|
| 413 acima do teto; 415 sem `Content-Type` aceito | `rejects a body above 2 MB…`, `rejects other media types…` |
| 401 e 429 sem tratar o corpo grande | `answers 401…`, `answers 429 above the quota…` |
| cotas por usuário e por organização, recusas contam | `Import quotas` |
| malformado, não UTF-8, profundidade, Swagger 2.0 → 422 | dataset de recusas (JSON e YAML) |
| `$ref` externo sem rede nem disco | dataset de recusas + busca no código |
| "billion laughs" | `rejects YAML aliases that expand into millions of nodes` |
| ciclo e expansão acima do teto | dataset de recusas e `OpenApiParserTest` |
| mesmo conteúdo, uma versão; simultâneos → 409 | `returns the existing version…`, `refuses a second concurrent import…` |
| versão imutável por SQL direto | `ApiSpecificationIntegrityTest`, `ApiEndpointIntegrityTest` |
| isolamento e FK composta | `ProjectTreeSecurityTest`, testes de integridade |
| recusa auditada com motivo e hash, sem conteúdo | dataset de recusas |

### Riscos residuais

- **Schemas recursivos são recusados** (resolvido no T07). O ADR manda recusar ciclo de
  `$ref`, e isso pega schemas como `Category.children → Category`, comuns
  em contratos reais. Desde o T04 cada alvo é percorrido uma vez, então
  aceitar a recursão já não traz risco de explosão. Recomendação: decidir
  antes do primeiro piloto se o ciclo passa a ser aceito.
- A Policy `import` não se distingue de `view` enquanto todo papel tiver as
  duas chaves (catálogo fixo do ADR-0011).
- Tempos medidos na máquina de desenvolvimento (Windows, sem JIT); medir de
  novo no servidor se os contratos crescerem.
- O limite de 2 MB depende de o Laravel excluir middleware pelo nome exato
  com parâmetro; o `RouteCoverageTest` falha se isso mudar.
- Um processo morto segura o lock da organização por até 30 s.
- YAML sem aspas lê datas como número: `version: 2024-01-01` é recusado
  com mensagem clara; o cliente precisa pôr aspas.
- O inventário é mínimo (contestação 13).

### Findings

- **Novos no JUDGE e resolvidos:** FIND-039 (Low) e FIND-040 (Low).
- **Achado no T07, resolvido no T08:** FIND-041 (Low), anterior à mudança.
- **Achados no T08, resolvidos no T09:** FIND-042 e FIND-043 (Low), anteriores à mudança.
- Detalhes em [findings](../../findings/README.md).

Verificações do T06: 21 testes novos, suíte completa com 871 testes (4.623
assertions), `composer lint` e `composer analyse` aprovados em 19/11/2026.

### Encerramento da fase (2026-12-02)

- **Catálogo visual fora do P3.** O P3-UI01 previa telas Blade, mas o admin
  não tem nenhuma tela de organização, projeto ou aplicação, e o perfil
  global `Admin` não recebe permissão dentro de tenants
  ([ADR-0012](../../architecture/decisions/ADR-0012-project-tree-tenant-integrity.md),
  item 16). O catálogo é uma tela do cliente e vai para o workspace Vue
  (P13), sobre a API já entregue.
- **Teste instável corrigido.** Quatro testes de arquivar/restaurar
  ordenavam a trilha por `created_at`. A coluna vem do `CURRENT_TIMESTAMP`,
  que é o início da transação, e o `RefreshDatabase` roda o teste inteiro
  numa só: os eventos sempre empatavam e a ordem era indefinida. Agora
  ordenam por `id` (ULID, monotônico no processo). Nenhum código de
  produção mudou; suíte com 871 testes (4.623 assertions), `composer lint`
  e `composer analyse` aprovados.

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Decisão |
|---|---|---|---|---|
| Precisão maior em `audit_logs.created_at` | não para os testes | `id` ULID | `orderBy('id')` | não criada; a consulta da trilha no P8 decide a própria ordenação |

## T07 — `$ref` recursivo (2026-12-02)

O parser seguia o alvo de cada `$ref` e somava um nível por salto. Só tirar
o erro de ciclo teria dois efeitos: o `while` dos path items entraria em
loop infinito, e contratos interligados continuariam recusados pela
profundidade 64. A travessia deixou de seguir o alvo (ele já está no
documento), e `definitionOf()` confere se a cadeia chega a uma definição.

| Entrada | Antes | Depois |
|---|---|---|
| 900 schemas recursivos, 11 referências cada (1,3 MB) | recusado (profundidade) | aceito em 0,04 s |
| 1.900 paths sobre cadeia de 4.900 referências | recusado (profundidade) | aceito em 0,05 s |
| alvo de 3.000 campos com 9.000 referências | aceito em 0,04 s | aceito em 0,03 s |
| bomba de aliases YAML (393 bytes) | recusada em 0,24 s | recusada em 0,22 s |

| Mutação | Resultado |
|---|---|
| Sem a detecção de cadeia circular | pega: a suíte não termina |
| Travessia sem conferir a referência | pega |
| Travessia volta a seguir o alvo | pega: recursão e 100 schemas encadeados |
| Path item resolve um salto só | pega |
| Pointer da primeira referência da cadeia | pega |
| Próximo `$ref` externo tratado como local | pega |
| Sem o teto de referências | pega |
| Memória não reiniciada entre documentos | pega |
| Cadeia não lembrada | pega: orçamento de 5 s |

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| `definitionOf()` | sim: path items e validação, com memória | `resolveReference()` (um salto) | — | não se aplica | criado; substitui o `while` e o percurso por alvo |
| `$walkedReferences` | não | — | — | não se aplica | removido |
| Biblioteca OpenAPI | não | parser próprio | — | não se aplica | não adotada |
| Migration ou reprocessamento | não: a recusa nunca gravou versão | — | — | não se aplica | não criado |

Sem Abstraction Review nesta task: nenhum padrão se repetiu. Suíte completa
com 884 testes (4.643 assertions), `composer lint` e `composer analyse`
aprovados.

## T08 — JSON pointer só em erro (2026-12-02)

O pointer era montado em cada nó, e uma chave enorme era copiada uma vez por
filho (FIND-041). Os segmentos agora viajam num array (até 64 posições), e
`error()` os junta só quando há erro a reportar.

| Entrada | Antes | Depois |
|---|---|---|
| chave de 1 MB com 333 mil listas vazias (2 MB) | aceito em 25,8 s | aceito em 0,37 s |
| chave de 1 MB com 9.900 referências | aceito em 1,52 s | aceito em 0,03 s |
| 300 mil listas na profundidade 60 | aceito em 0,41 s | aceito em 0,40 s |

| Mutação | Resultado |
|---|---|
| Pointer montado em cada nó | pega: orçamento de 5 s |
| Pointer sem escape | pega |
| Segmento do filho perdido | pega |
| Pointer sem o `$ref` final | pega |
| Sem o teto de profundidade | pega |

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| Segmentos no lugar do texto | sim | `$pointer` e `$depth` | array do PHP | não se aplica | alterado; `$depth` saiu (é a contagem dos segmentos) |
| Classe `JsonPointer` | não: um consumidor | `escape()` | `implode` e `array_map` | não se aplica | não criada |

Sem Abstraction Review: nenhum padrão se repetiu. 889 testes (4.653
assertions), `composer lint` e `composer analyse` aprovados. A mesma revisão
conferiu a regex de `pathTemplate()`, no PHP e no índice: sem custo quadrático
medido (400 KB em menos de 0,01 s no PHP, 32 KB no PostgreSQL).

## T09 — Path longo e caractere NUL (2026-12-02)

O PostgreSQL recusa uma entrada de índice acima de 2.704 bytes e não guarda
NUL. O parser não conferia nenhum dos dois, e o `RejectInvalidUtf8` também
deixava o NUL passar, porque U+0000 é UTF-8 válido.

| Entrada | Antes | Depois |
|---|---|---|
| path de 3.001 caracteres que não comprime | 500 (`54000`) | 422 auditado |
| paths `/a\u0000b` e `/a` juntos | 500 (`23505`) | 422 auditado |
| recusa com NUL no pointer | 500 (`22P05`), fora da trilha | 422 auditado, pointer com `\u0000` |
| byte NUL num comentário YAML | 201, original gravado cortado | 422 auditado |
| NUL em campo JSON, formulário ou query | 201, 302 ou 200 | 400 |
| NUL na senha (`POST /users`) | 500 (bcrypt) | 400 |

Treze mutações, todas pegas: cada uma das quatro checagens de NUL do parser, o
pointer, o limite em caracteres, o limite deslocado em um, o limite maior que
o do índice, a checagem do middleware, as chaves, os valores aninhados, a
query e o JSON bruto.

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| Teto de path | sim | limites do parser | o índice recusa, mas com 500 | não se aplica | constante e uma checagem |
| `rejectNullCharacter()` | sim: quatro usos no parser | não | PHP (`str_contains`) | não se aplica | criado, privado |
| NUL nas demais entradas | sim | `RejectInvalidUtf8` | `TrimStrings` só tira das pontas | não se aplica | mesmo middleware, uma travessia com a checagem por parâmetro |
| Middleware novo | não | `RejectInvalidUtf8` | — | não se aplica | não criado; o nome antigo fica, e o docblock diz o que mais ele recusa |
| Regra de validação por campo | não | — | — | não se aplica | não criada; teria de ser lembrada em cada request (ADR-0013) |
| Checagem do path da URL | não | ULID e `whereNumber` | 404 | não se aplica | não criada; teste registra o 404 |
| CHECK ou coluna nova | não | — | o tipo `text` já não guarda NUL | não se aplica | não criado |

Sem Abstraction Review: o parser e o middleware respondem de formas diferentes
(422 auditado e 400), e uma linha de `str_contains` não pede abstração. 913
testes (4.736 assertions), `composer lint` e `composer analyse` aprovados.

## Abstraction Review

**1. O que se repetiu:** a especificação é o quarto nível da árvore. Ela
reaproveitou, sem cópia, o lock de ancestrais, a regra de slug e os scopes
de listagem que a Abstraction Review do P2 pediu. Continuaram repetidos a
exceção de lifecycle, o status controller, os quatro eventos e a Policy.

**2. O que merece abstração:** nada novo. A regra do P2 segue valendo para
exceções, eventos e Policies: as mensagens e a profundidade da cadeia fazem
parte do contrato de cada nível.

**3. O que continua específico:** as rotas rasas, a ausência de criador e a
versão append-only são só da especificação.

### Abstraction Review do T05

O inventário trouxe o **segundo caso de busca por texto**: o
`SearchableByName` busca em `name`, e o `ApiEndpoint` busca em `path` ou
`operation_id`.

**1. O que se repetiu:** escapar `%`, `_` e `\` do texto do cliente e
montar `%texto%` para o `whereLike`; o `when($search !== null)`.

**2. O que merece abstração:** o padrão literal. Na próxima fase que buscar
texto, o `SearchableByName` pode virar um scope que recebe as colunas, e o
escape fica num lugar só. Não foi feito agora: a regra do projeto proíbe
abstrair na mesma fase em que a repetição aparece.

**3. O que continua específico:** quais colunas entram na busca, e se a
busca combina colunas com `OR`.
