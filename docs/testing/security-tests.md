# Testes de segurança e invariantes

[← Testes](README.md) · [Invariantes](../security/security-policies.md) · [Threat model](../security/threat-model.md)

Os testes abaixo existem para **impedir regressões de segurança**, não para
aumentar cobertura. Cada linha liga uma invariante ao teste que falharia se
ela quebrasse.

## Suíte de regressão da Fase 3.2: `tests/Feature/Security/`

Todos usam **tokens Sanctum reais** (`Authorization: Bearer`) através dos
helpers de `tests/Pest.php`, então cada requisição passa por
`auth:sanctum` → resolução do token → ability → permissão → Policy →
controller. `actingAs()` não faria isso, porque anexa um `TransientToken`
que passa em qualquer ability.

| Helper (`tests/Pest.php`) | Uso |
|---|---|
| `tokenFor($user, $abilities)` | cria um token real e devolve o texto claro |
| `asToken($user, $method, $uri, $data, $abilities)` | envia a requisição com um token novo, depois de `forgetGuards()` (o app de teste mantém o usuário resolvido entre requisições) |
| `seededUser('admin'\|'dev'\|'viewer')` | usuários do seed |
| `profileWithPermissions([...])`, `userWithPermissions([...])` | perfil customizado com exatamente as flags pedidas, por exemplo `['users' => ['view', 'update']]` |
| `adminUser()`, `adminLogin($user, $password = null)` | usuário com o perfil `admin`; login pelo formulário real, com a senha da factory quando nenhuma é passada |

### Credenciais nos testes (P2.5-T08)

O GitHub apontou uma senha literal num teste (`'secret-password'`). Desde
então, nenhum teste nem factory traz senha literal:

| Situação | Fonte da senha |
|---|---|
| Usuário criado pela factory (inclusive `adminUser()`) | `UserFactory::password()`: aleatória a cada execução, gerada com `Str::password()` e calculada uma vez |
| Usuário semeado (`seededUser()`) | `UserFactory::password()` injetada em `security.seed.user_password` antes do `DatabaseSeeder`; produção usa `NAPI_SEED_USER_PASSWORD` apenas em `local`/`testing` (FIND-038) |
| Senha errada, senha nova ou senha própria de um teste | `Str::password()` |
| Valor que é o próprio assunto de uma validação | literal curto (menos de 6 caracteres, como `'short'`) |

`tests/Unit/TestCredentialsTest.php` varre `tests/` e `database/factories`.
Ele falha, com arquivo e linha, quando encontra:

- a chave `password` ou `password_confirmation` com um literal de 6 ou mais
  caracteres sem espaço;
- um literal assim como senha de um helper de login;
- um `Hash::make()` de literal.

Mensagens de erro (que têm espaço) e o seeder de demonstração ficam fora.
Um alerta antigo que ainda esteja no histórico do git deve ser fechado no
GitHub como "used in tests", porque não era credencial real.

Cada arquivo começou **falhando** contra o código da Fase 3.1 (80 testes: 14
passavam, 28 falhavam e 38 davam erro por esquema ausente), e só passou com a
correção correspondente.

| Arquivo | Testes | Findings | Garante |
|---|---|---|---|
| `TokenAbilityTest` | 14 | FIND-001, 015, 020 | token inválido → 401; `read` permite GET e bloqueia POST/PUT/DELETE; `delete` exigido para DELETE; `write` não passa pela permissão IAM; token não emite token mais poderoso; token de login faz tudo que o dono pode; teto de 7 dias; token alheio → 404 |
| `DisabledUserAuthenticationTest` | 6 | FIND-003 | token de usuário desativado → 401 (mesmo sem limpeza); soft delete → 401; desativar apaga tokens; outras atualizações não; login inativo sem token |
| `AuthorizationMatrixTest` | 23 | FIND-004, 005, 007, 009 | `hasPermission()` real e fail-closed; admin implícito; `is_active` de menu não afeta autorização; perfil customizado funciona via HTTP; listagem e detalhe coerentes; `dev` só autoatendimento; renomear menu não quebra acesso; `key` imutável; menu de sistema só excluído pelo Administrador; `is_system` de menu ignorado na entrada |
| `PrivilegeEscalationTest` | 15 | FIND-004, 011, 021 | atribuir perfis sem `users.update`; atribuir a si; conceder `admin`; conceder perfil acima do próprio; rebaixar/editar/excluir administrador; alterar matriz sem permissão; editar a matriz do próprio perfil; conceder flag que não tem; perfil `admin` fora da matriz e perfis de sistema fora do alcance de delegados; menu inexistente → 422; revogar tudo |
| `AdminInvariantTest` | 7 | FIND-006 | último admin ativo → 409; admin inativo e admin excluído não contam; com dois admins ativos a mudança passa; exclusão via Action respeita a invariante; rejeição não gera auditoria |
| `AuditIntegrityTest` | 8 | FIND-002, 012, 013, 017 | `count() === 1` para login, logout, atribuição, matriz, usuário (criar/alterar/excluir) e token (criar/revogar); ator correto; `assigned_by` no pivot; contexto vem do evento, não da sessão |
| `RouteCoverageTest` (Fases 4.2 e 5.1) | 11 | FIND-021, 022 | toda rota `api/*` exceto login tem `auth:sanctum` e `token.ability`; toda rota autenticada da API tem `permission:` ou está na lista explícita de autoatendimento; nenhuma rota da API inicia sessão (`statefulApi` desligado); toda rota `admin*` está no grupo `web`, exige `auth` (exceto landing e login) e `admin.access` (exceto login e logout); toda rota `admin/*` de recurso tem `permission:`; visitante e `dev` são barrados em **todas** as rotas internas do admin |
| `RouteCoverageTest` (P2.5-T05) | — | FIND-037 | toda rota, exceto `/up` e as de desenvolvimento do Boost, roda `LimitRequestBodySize` e `RejectInvalidUtf8` antes do binding |
| `RouteCoverageTest` (P2.5-T06) | — | FIND-035 | as rotas de tokens e de confirmação de senha do admin entram numa lista explícita de autoatendimento, como as da API |
| `RouteCoverageTest` (+2, P2) | — | ADR-0012 | toda rota `organizations/{organization}/*` com parâmetro filho exige scoped binding; nenhuma rota da árvore de projetos é `DELETE` |
| `RouteCoverageTest` (+1, P3-T04) | — | ADR-0014 | o import OpenAPI é a única rota sem o limite de 64 KB: aplica 2 MB por último, depois de `auth:sanctum`, `throttle:api-imports` e da permissão |
| `ApiInventory/ApiSpecificationImportTest` (P3-T04, +15 no JUDGE, +5 no T09) | 53 | ADR-0014, FIND-039, 040, 042, 043 | import JSON e YAML (quatro media types); numeração e diff; reimport idempotente sem auditoria; 200 KB aceito; rollback quando a trilha falha; 422 auditado sem conteúdo (JSON quebrado, não UTF-8, Swagger 2, `$ref` remoto sem rede, ciclo, YAML acima de 512 KB); 415 e 413 sem auditoria; anônimo → 401 antes do teto; token sem `write` → 403; import concorrente → 409; ancestral arquivado → 409; não-membro → 404; cotas de 10/h por usuário e 30/h por organização, sem estranho gastar a cota do tenant. JUDGE: YAML malformado e não UTF-8; tags `!php/const`, `!php/object` e `!php/enum` recusadas; JSON acima de 64 níveis; `$ref` relativo, `file://` e `//host`; título, `info.version` e `openapi` longos → 422 (antes 500); 255 caracteres acentuados passam; versões por especificação e por formato; 429 antes do teto de corpo |
| `ProjectTreeSecurityTest` (P2-T05; versões no JUDGE do P3) | 76 | ADR-0012, ADR-0014 | auditoria das 12 escritas da árvore (1 linha exata; rollback quando a trilha falha); 404 em **todas** as rotas `organizations.projects.*` para não-membro, membro de outra organização, membership desativada e admin global, sem escrita nem trilha; usuário de duas organizações misturando ids numa URL (404); papel da organização da rota, não o mais forte (403); ids malformados (404); `PATCH` ignora tenant, pai, criador e `archived_at` |
| `LoginThrottleTest` (P2.5-T02, +1 no T05) | 15 | FIND-016, 018, 027 a 030, 033, 034 | orçamento único admin × API; contadores por identidade, identidade + IP e IP; decisão pelo incremento; resposta uniforme; proxies; limite por usuário, com uma cota só para API e sessão do admin. Senhas geradas por teste com `Str::password()`, sem literais |
| `PrivilegedTokenBoundaryTest` (P2.5-T06) | 8 | FIND-035, 036 | conta privilegiada (admin ou delegado com uma seção) recebe 403 sem token no login e no `POST /tokens`; owner de Organization continua com login na API; token derivado limitado pela validade efetiva da origem, inclusive token de login sem `expires_at`; limpeza diária agendada |
| `InputLimitsTest` (P2.5-T03) | 10 | FIND-031, 032 | corpo acima de 64 KB → 413 antes da autenticação, na API e no admin; exatamente 64 KB passa; corpo sem `Content-Length` também é medido; senha acima de 255 recusada antes de qualquer contador; `profile_ids` até 50; `abilities` até 3; e-mail e senha até 255 na criação de usuário; `GET /tokens` paginado no envelope comum, sem o segredo |
| `MalformedInputTest` (P2.5-T04, +7 no P3-T09) | 14 | FIND-026, 043 | caractere NUL → 400 no JSON (valor, chave e valor aninhado), na query, no formulário e na senha (antes 500), e 404 no path; UTF-8 inválido → 400 na query da API (antes 500), no path (antes do binding), no JSON bruto (antes 422) e no formulário do admin (valor, chave e valor aninhado; antes 500), sem gravar nada; acento e emoji continuam passando na query, no JSON e no formulário |
| `MenuTreeTest` | 7 | FIND-010 | admin vê todos os ativos; inativos (raiz e filho) ocultos; filho sem `view` oculto; filho de pai oculto oculto; `dev` recebe 200 com árvore vazia; mais de um nível; aparecer na árvore não concede acesso |

## Área administrativa: `tests/Feature/Admin/` (Fase 4.2)

`UserManagementTest` (44 testes) prova que a área administrativa usa as
mesmas regras da API:

| Grupo | Garante |
|---|---|
| Acesso | `dev` e `viewer` não abrem sessão nem geram auditoria de login; sessão existente sem acesso é encerrada; quem perde o perfil perde a sessão; perfil customizado com `users.view` entra; permissão de área sem tela não dá entrada; permissão ausente numa página → 404; botões sem permissão não aparecem |
| Listagem e detalhe | perfis carregados antecipadamente; CPF, hash de senha e telefone não aparecem; paginação de 15; busca por nome ou e-mail, sem curingas LIKE; `dev` não lista nem inspeciona; usuário excluído → 404 |
| Criação e edição | senha com hash e fora da auditoria; `is_active`, `is_admin` e `profile_ids` ignorados; mensagens de validação sem eco da senha; `users.create`/`users.update` exigidos (404); não-admin não edita administrador (403); só os campos alterados são auditados |
| Status | desativar revoga tokens (token antigo → 401), remove sessões (`database`) e audita; sessão web existente fica inutilizável; ninguém se desativa (403, sem botão); não-admin não desativa administrador; último admin ativo protegido pela Action; reativar não devolve tokens nem sessões |
| Perfis | `assigned_by` com o ator; formulário vazio remove tudo; autoescalação e concessão de `admin` por delegado → 403; delegado só concede o que tem; último admin → redirect com mensagem e sem auditoria |
| Entre canais | desativação e reativação pela API usam a mesma Action e auditoria; a mesma Policy responde pela API (403/404 e ability `read` → 403); a mesma exceção dá 409 na API e mensagem na web; criação pela API ignora `is_active` |

A sessão web não autentica a API. Isso foi verificado com HTTP real (cookie
→ 401), porque nos testes o session store em memória é compartilhado entre
requisições e a reprodução daria um falso 200. A garantia permanente é
estrutural, em `RouteCoverageTest`.

## Administração de perfis e menus (Fases 4.3 e 4.4)

`ProfileManagementTest` (32) e `MenuManagementTest` (42), mais 3 testes em
`AuditIntegrityTest` para o CRUD pela API.

| Grupo | Garante |
|---|---|
| Lista de perfis | identificador, tipo, usuários e permissões concedidas (Administrador "todas (implícito)"); paginação de 15; o número de consultas não cresce com o número de perfis; 404 sem `profiles.view`; a seção aparece só para quem pode ver perfis |
| Criação e edição de perfil | perfil nasce personalizado e sem permissões, mesmo com `is_system` no payload; auditoria única; mensagens em português (nome vazio, `slug` inválido ou em uso); só os campos alterados são auditados, e atualização sem mudança não registra nada; perfis de sistema: o Administrador cria, edita, desmarca e exclui; quem não é Administrador recebe 403, e `is_system` enviado por ele é 422 nos dois canais; o perfil `admin` mantém o identificador (request e caso de uso) e continua de sistema |
| Exclusão de perfil | exclui personalizado sem usuários, com a matriz, e audita `slug`/`name`; recusa sistema e perfil com usuários (403); a Action recusa perfil com usuários mesmo sem a Policy; a exceção vira 409 na API e mensagem no admin |
| Matriz | todas as áreas por chave e as quatro ações; o que é salvo vale na hora para quem tem o perfil, e o que é retirado também; auditoria com booleanos reais; só leitura sem `permissions.update` (PUT → 404); não-admin não concede o que não tem, pelo admin e pela API (403), mas concede o que tem; células que ele não pode conceder ficam desabilitadas; ninguém além do Administrador edita a matriz de um perfil que tem; matriz de perfil de sistema só pelo Administrador; Administrador apresentado com permissões implícitas |
| Lista de menus | hierarquia em ordem (submenu sob o pai, com profundidade); uma consulta só, qualquer que seja o número de menus; 404 sem `menus.view`; perfil só com menus entra no admin e vê só essa seção |
| Criação e edição de menu | menu nasce personalizado, auditado uma vez; formato e unicidade da chave, rota única, rótulo e ordem validados em português; a área nova vale na hora para o Administrador e para mais ninguém; só os campos alterados são auditados; a chave não muda, pela request (admin e API) nem pela Action; a edição mostra a chave como texto; campo omitido é erro, opcional pode ser limpo |
| Hierarquia | o próprio menu, um filho ou um neto como pai → recusado pelo admin e pela API; o banco recusa pai igual ao id; mover um ramo e voltar à raiz funciona; o seletor de pai não oferece o próprio ramo |
| Exclusão de menu | exclui menu sem submenus com as permissões e audita a chave, avisando quantos perfis perdem acesso; recusa sistema e menu com submenus (403); a Action recusa menu com submenus mesmo sem a Policy; exige `menus.delete` |
| Perfis de um menu | lista todos os perfis com as ações no menu (Administrador implícito, perfis de sistema sem campos); vincular não mexe nas outras linhas do perfil; desmarcar tudo desvincula; só os perfis alterados são gravados e auditados; só leitura sem `permissions.update` (PUT → 404); anti-escalação igual à da matriz do perfil, e um envio com uma linha proibida não grava nenhuma; perfil de sistema só pelo Administrador, e o perfil `admin` por ninguém; perfil inexistente → 422 |
| Navegação e identidade | menu desativado pelo admin some da árvore da API e volta quando reativado; submenu sem `view` não aparece para o perfil; trocar rótulo e rota do menu `users` não muda a permissão `users.view` |

## Tokens no admin (P2.5-T06)

`Admin/TokenManagementTest` (13) cobre a única forma de uma conta
privilegiada obter token ([autenticação](../security/authentication.md#conta-privilegiada)).

| Grupo | Garante |
|---|---|
| Confirmação de senha | o formulário pede a senha e volta para ele depois; depois de 5 minutos pede de novo e nenhum token é criado; senha errada não confirma a sessão; erros na confirmação gastam a cota compartilhada com os logins (a API passa a responder 429) |
| Tela | token de 8 horas com as abilities escolhidas, 201 com `Cache-Control: no-store`, o texto puro não passa pela sessão nem reaparece na lista, e o token funciona na API dentro das abilities; só validades 1, 8 e 24 h e abilities do catálogo; lista só os tokens do próprio usuário; revogação auditada; token alheio → 404 |

## Security Lab: `tests/Feature/SecurityLab/` (Fases 5.1 e 5.2)

103 testes (52 na Fase 5.1), mais 3 em `RouteCoverageTest`. Rodam com o
laboratório ligado por `config()`; os testes da feature flag o desligam
explicitamente.

| Arquivo | Testes | Garante |
|---|---|---|
| `SecurityLabAccessTest` | 31 | visitante → landing; usuário do admin sem a permissão → 404 nas cinco rotas; `dev` → sessão encerrada; `security-lab.view` vê os dois testes mas não executa nenhum (404, sem formulário); `admin` pela permissão implícita; perfil só com o laboratório entra no admin e vê só a seção dele; operator desativado perde a sessão. **Flag**: padrão desligado; desligado → 404 até para `admin`, menu oculto, permissão do laboratório não vale como acesso, `RunIdorTest` e `RunMassAssignmentTest` recusam sem gravar nem escrever nada, seeder não cria personas; personas não conseguem autenticar |
| `IdorTestExecutionTest` | 23 | vulnerável → `completed`/`allowed`/`exposed`; protegido, mesmo par → `completed`/`denied`/`protected`; dono lendo o próprio recurso nunca é exposição (nos dois cenários); a interface mostra o conteúdo só quando exposto; matriz da `SecurityLabResourcePolicy` (dono, não dono, `admin` sem exceção); operator ≠ actor gravados; sessão continua com o operator; 1 execução = 1 auditoria, com o operator; conta real como actor e registro de tabela real como alvo são recusados; a FK recusa alvo não sintético; só personas listadas; mensagens de validação; falha técnica → `error`/`inconclusive`; CHECK constraints recusam falha com resultado de segurança |
| `MassAssignmentTestExecutionTest` (Fase 5.2) | 36 | vulnerável → `completed`/`allowed`/`exposed`, com `name` e `is_approved` alteradas; protegido, mesmo payload → `completed`/`denied`/`protected`, só `name` alterada; payload só com a propriedade permitida nunca é exposição (nos dois cenários); a interface marca a alteração indevida só quando exposto; **repetibilidade**: a linha do documento fica idêntica depois de cada cenário, e a sequência vulnerável/protegido/vulnerável/protegido dá sempre o mesmo veredito a partir do mesmo estado; `Model::unguard()` não é usado; operator gravado e actor = dono do alvo; sessão continua com o operator; 1 execução = 1 auditoria, com o operator; registro de tabela real como alvo e propriedade fora do experimento (`owner_user_id`) são recusados; mensagens de validação; alvo inexistente e escrita recusada pelo banco (UNIQUE) → `error`/`inconclusive`, com a execução gravada e o documento intacto; histórico só deste teste, paginado, legível sem o alvo e com o nome do payload escapado; a execução de um teste não aparece como resultado na página do outro; **abrir uma execução pelo histórico** (`?run=`): mesmo resultado de quando rodou, com só `view` e sem executar nada, um único item marcado como atual, painel vazio para id desconhecido, texto qualquer, lista ou execução de outro teste, seleção mantida na paginação, e a execução recém-feita vence a escolhida |
| `SecurityLabHistoryTest` | 13 | lista veredito, cenário, actor, alvo e operator; mais recente primeiro; paginação de 10; relações carregadas antecipadamente; abrir uma execução pelo histórico, com os mesmos casos do Mass Assignment (EXPOSED reexibe o conteúdo sintético, PROTECTED a negação pela Policy); conteúdo exposto não se repete no histórico; execução legível depois de o alvo ser excluído; nomes escapados |
| `RouteCoverageTest` (+3) | — | toda rota `admin/security*` tem `security.lab`; nenhuma recebe identificador de recurso; não há rota do laboratório na API nem pública |

Verificação por mutação (Fase 5.1): os testes falham ao trocar a Policy do
cenário protegido por `true`, ao fazer a Policy permitir todos, ao ignorar o
dono no veredito, ao tirar a flag das rotas, da Action ou da navegação, e ao
tratar erro como `protected`.

Verificação por mutação (Fase 5.2), doze alterações em `RunMassAssignmentTest`
e ao redor, todas detectadas: cenário protegido repassando o payload inteiro;
cenário vulnerável filtrando o payload; flag ignorada pelo caso de uso;
veredito invertido; resposta observada invertida; erro lido como `protected`
(barrado também pelo CHECK do banco); operator trocado pelo actor; sessão
entregue ao actor; `commit` no lugar do `rollBack`; histórico sem filtro por
teste; payload aceitando qualquer chave; rota de execução pedindo só `view`.

## Invariante → teste

| Invariante | Teste | Arquivo |
|---|---|---|
| INV-01 autenticação obrigatória | `returns 401 when accessing protected route without token`, `rejects an invalid bearer token` | `IAM/AuthenticationTest`, `Security/TokenAbilityTest` |
| Rate limit de login | `rate limits login after 5 failed attempts from the same origin` | `IAM/AuthenticationTest` |
| Orçamento único admin × API, nos dois sentidos | `blocks the API login after failures on the admin form`, `blocks the admin form after failures on the API login` | `Security/LoginThrottleTest` |
| Contadores por identidade e por IP | `keeps limiting an account when the attacker rotates IPs`, `keeps limiting an origin when the attacker rotates e-mails…` | `Security/LoginThrottleTest` |
| Grafias do e-mail somam no mesmo contador | `treats every spelling of an e-mail as the same identity` | `Security/LoginThrottleTest` |
| Decisão pelo valor do incremento atômico | `decides on the value the atomic increment returns…` (mock estrito: qualquer leitura falha) | `Security/LoginThrottleTest` |
| Resposta e tempo iguais para e-mail inexistente, inativo e senha errada | `gives the same answer and the same wait…` | `Security/LoginThrottleTest` |
| Proxies confiáveis | `ignores X-Forwarded-For when no proxy is trusted`, `counts the forwarded client IP behind a trusted proxy` | `Security/LoginThrottleTest` |
| Limite por usuário nas rotas autenticadas | `limits a user across all of their tokens…`; cobertura de toda rota em `RouteCoverageTest` | `Security/LoginThrottleTest`, `Security/RouteCoverageTest` |
| Mensagem uniforme | `rejects invalid password` | `IAM/AuthenticationTest` |
| Logout revoga tokens | `logs out and revokes tokens` | `IAM/AuthenticationTest` |
| INV-02 gerenciar perfis exige permissão | `blocks viewer from creating profile`, `lets a custom profile with the permission use the endpoint`, `denies with 404 when the permission is missing` | `IAM/ProfileTest`, `Security/AuthorizationMatrixTest` |
| INV-03 matriz sem escalação | `Permission matrix escalation` (6) | `Security/PrivilegeEscalationTest` |
| INV-04 perfil de sistema só para o Administrador; `admin` fixo | `blocks deletion of system profile`, `keeps the administrator profile out of the matrix, including for admin`, `keeps system profiles out of reach of delegates`, `keeps system profiles out of reach of everyone but the administrator`, `keeps the identifier of the administrator profile…` | `IAM/ProfileTest`, `Security/PrivilegeEscalationTest`, `Admin/ProfileManagementTest` |
| INV-05 perfil com usuários | `blocks deletion of profile with users`, `prevents deleting a profile that still has users` | `IAM/ProfileTest`, `IAM/AuthorizationTest` |
| INV-06 menu com filhos ou de sistema | `blocks deletion of menu with children`, `does not allow deleting a system menu` | `IAM/MenuTest`, `Security/AuthorizationMatrixTest` |
| INV-07 auto-exclusão | `blocks admin from deleting themselves` | `IAM/AuthorizationTest` |
| INV-08 admin ativo | `AdminInvariantTest` (7), `blocks removing last admin` (409) | `Security/AdminInvariantTest`, `IAM/UserProfileSyncTest` |
| INV-09 ninguém concede mais do que tem | `Profile assignment escalation` (7), `blocks user from assigning profiles to themselves` | `Security/PrivilegeEscalationTest`, `IAM/UserProfileSyncTest` |
| INV-10 listagem = detalhe | `keeps list and detail consistent…`, `limits dev to self-service`, `prevents user from viewing other users`, `allows user to view themselves through /auth/me` | `Security/AuthorizationMatrixTest`, `IAM/AuthorizationTest` |
| INV-11 entrada não define autorização | `has fillable protection`, `does not accept is_system from the client`, `does not allow changing a menu key`; demonstração em `Mass Assignment scenarios` | `UserTest`, `Security/AuthorizationMatrixTest`, `SecurityLab/MassAssignmentTestExecutionTest` |
| INV-12 tokens do dono | `returns 404 when revoking a token that is not the caller's` | `Security/TokenAbilityTest` |
| INV-13 uma entrada por evento | `AuditIntegrityTest` (11), `leaves no audit trail for a rejected change` | `Security/*` |
| INV-14 trilha sobrevive | `force deleting a user nullifies its audit logs instead of deleting them` | `UserTest` |
| INV-15 e-mail único | `email is unique`, `email is case-insensitive (citext)` | `UserTest` |
| INV-16 inativo não autentica | `DisabledUserAuthenticationTest` (6) | `Security/DisabledUserAuthenticationTest` |
| INV-17 token não excede abilities | `TokenAbilityTest` | `Security/TokenAbilityTest` |
| Conta privilegiada sem token pela API (P2.5-T06) | `refuses a token to a privileged account on the API login (403)`, `treats an account with any admin area section as privileged`, `refuses POST /tokens to a privileged account…`, `keeps the API login for an organization owner…` | `Security/PrivilegedTokenBoundaryTest` |
| Token derivado não vive mais que a origem (P2.5-T06) | `never lets a derived token outlive the token that minted it`, `caps a token minted by a login token…`, `keeps the requested lifetime when it ends before the parent` | `Security/PrivilegedTokenBoundaryTest` |
| Token no admin só com senha recente (P2.5-T06) | `asks for the password before the token form…`, `asks again once the confirmation is older than five minutes`, `rejects a wrong password…`, `spends the login budget shared with the API and the admin form` | `Admin/TokenManagementTest` |
| Token do admin exibido uma vez, curto e auditado (P2.5-T06) | `issues a short-lived token, shows it once and never stores it in the session`, `only accepts the offered lifetimes…`, `revokes the user's own token and audits it`, `answers 404 for another user's token` | `Admin/TokenManagementTest` |
| Limpeza diária de tokens vencidos | `prunes tokens expired for over a day, every day` | `Security/PrivilegedTokenBoundaryTest` |
| INV-18 identidade estável de permissão | `Stable permission keys` | `Security/AuthorizationMatrixTest` |
| INV-19 sessão no admin só com acesso | `Admin area access`, `keeps guests and users without admin access out of every internal admin route` | `Admin/UserManagementTest`, `Security/RouteCoverageTest` |
| INV-20 dois adapters, mesmas regras | `Same rules through the API and the admin area`, `does not issue an API token on web login` | `Admin/UserManagementTest`, `Admin/AdminShellTest`, `Security/RouteCoverageTest` |
| INV-21 laboratório só onde foi ligado | `Security Lab feature flag`, `puts every Security Lab route behind the feature flag` | `SecurityLab/SecurityLabAccessTest`, `Security/RouteCoverageTest` |
| INV-22 vulnerável sem endereço, só dado sintético | `Synthetic data only` (dos dois testes), `has no route that serves a lab resource by its identifier`, `does not unguard the models to make the vulnerable write work` | `SecurityLab/*`, `Security/RouteCoverageTest` |
| INV-23 operator real, sessão intacta, falha ≠ proteção | `Operator, actor and session`, `Operational errors` (dos dois testes) | `SecurityLab/IdorTestExecutionTest`, `SecurityLab/MassAssignmentTestExecutionTest` |
| INV-24 teste que escreve não deixa estado | `Repeatability`, `stores the run and restores the document when the database refuses the write` | `SecurityLab/MassAssignmentTestExecutionTest` |
| INV-25 hierarquia de menus sem ciclos | `Hierarchy` | `Admin/MenuManagementTest` |
| INV-26 isolamento entre Organizations | `TenantIsolationTest` (5), inclusive id e membership trocados | `Tenancy/TenantIsolationTest` |
| INV-27 ao menos um owner válido por Organization | `OrganizationOwnerInvariantTest` (7), inclusive desativação/exclusão global | `Tenancy/OrganizationOwnerInvariantTest` |
| INV-28 auditoria é append-only e tem tenant | `Append-only audit trail` (3), eventos de Organization/Membership | `Tenancy/OrganizationTest`, `Tenancy/OrganizationMembershipTest` |
| INV-29 membership tem lifecycle e conjuntos fechados | duplicidade, usuário inativo, role/status inválidos, disable/reativação | `Tenancy/OrganizationMembershipTest` |
| INV-30 nenhum recurso da árvore referencia pai, criador ou responsável de outra organização | FK composta por SQL direto, trigger de imutabilidade | `Projects/ProjectIntegrityTest`, `Applications/ApplicationIntegrityTest`, `Environments/EnvironmentIntegrityTest` |
| INV-31 ancestral arquivado deixa a subárvore somente leitura | 409 em criar, alterar, arquivar e restaurar sob project ou application arquivados | `Applications/ApplicationTest`, `Environments/EnvironmentTest` |
| INV-32 arquivar exige `*.archive` ou ter criado o Project ancestral | matriz owner, manager e member; responsável não arquiva | `*Test` dos três recursos, `Security/ProjectTreeSecurityTest` |
| INV-33 toda escrita da árvore tem exatamente uma linha de auditoria atômica | as 12 operações, inclusive rollback | `Security/ProjectTreeSecurityTest` |
| INV-05/06 reconferidas sob lock | `keeps a profile with users even when the Policy is bypassed`, `keeps a menu with submenus even when the Policy is bypassed` | `Admin/ProfileManagementTest`, `Admin/MenuManagementTest` |
| Integridade de vínculos | testes de `force deleting … cascades` | `UserTest`, `ProfileTest`, `MenuTest` |

## Lacunas

| Lacuna | Motivo / relacionado |
|---|---|
| Corrida concorrente na invariante de administrador | `RefreshDatabase` usa uma única transação por teste, então duas conexões simultâneas não enxergam os dados. O lock foi verificado manualmente no PostgreSQL (INV-08) |
| Corrida concorrente na invariante de owner | A suíte cobre o protocolo e as falhas; o lock comum na linha da Organization serializa mudanças em memberships diferentes, mas o mesmo limite de `RefreshDatabase` impede um teste paralelo real |
| Escrita concorrente com arquivamento de ancestral (P2) | Mesmo limite de `RefreshDatabase`; o protocolo de locks (ancestrais `FOR SHARE`, linha `FOR UPDATE`, sempre de cima para baixo) está no ADR-0012 e foi verificado por revisão |
| 401 em cada rota individual de Profiles, Menus e Tokens | INV-01; o grupo é único, e o 401 é testado em `/auth/me` e com token inválido |
| Login falho auditado | adiado (FIND-012) |
| Corrida concorrente nos contadores de login | Mesmo limite de `RefreshDatabase`. O teste com mock estrito prova que a decisão vem do incremento; a concorrência real foi verificada manualmente no PostgreSQL (20 requisições paralelas: 5 × 422, 15 × 429) |
