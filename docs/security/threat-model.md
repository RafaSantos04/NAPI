# Threat model

[← Segurança](README.md) · [Findings](../findings/README.md) · [Security Lab](../modules/security.md)

Escopo: **somente o que existe hoje**: a API REST v1 do IAM, tenancy de P1,
a área administrativa e, desde a Fase 5.1, o [Security Lab](#security-lab) (dois testes desde a Fase 5.2). Criado
na Fase 3.1 e atualizado na Fase 3.2 com as mitigações implementadas (seção
[Mitigações da Fase 3.2](#mitigações-da-fase-32)).

**Status:** ✅ mitigado (há evidência no código e teste) · ⚠️ parcial · ❌ não mitigado.
"Confirmado em execução" indica que o comportamento foi reproduzido com um
teste; na Fase 3.2 esses testes passaram a ser permanentes em
`tests/Feature/Security/`.

**Fases relacionadas:** "Fase 4" é a área administrativa Blade; "Fase 5" é
a área de segurança/testes; "Hardening" indica correção sem fase definida.
Veja [phases](../phases/README.md).

## Ativos e atores

- **Ativos**: tokens, matriz de permissões, memberships, Organizations, dados
  de usuários e trilha de auditoria.
- **Atores**: anônimo; usuário autenticado sem perfil; `viewer`; `dev`;
  perfil customizado com permissões delegadas; `admin`; portador de um token
  vazado.

## Mitigações da Fase 3.2

### Privilege escalation through a read-only token

- **Antes**: vulnerabilidade confirmada. Um token só com `read` de um admin executou `DELETE /users/{id}` ([FIND-001](../findings/README.md#find-001--abilities-de-token-não-são-aplicadas)).
- **Mitigação**: `EnsureTokenAbility` exige `read`/`write`/`delete` pelo método HTTP em todas as rotas autenticadas; `POST /tokens` só emite subconjuntos das abilities do token atual.
- **Teste de regressão**: `tests/Feature/Security/TokenAbilityTest.php`.
- **Risco residual**: o login emite as três abilities, então o token de login vazado tem o poder do dono até expirar (7 dias) ou ser revogado. Tokens de sessão (`TransientToken`) passam em qualquer ability, sem impacto enquanto `statefulApi()` estiver desligado.

### Deactivated account keeps API access

- **Antes**: confirmado. Token emitido antes de `is_active = false` continuava com 200 ([FIND-003](../findings/README.md#find-003--usuário-desativado-continua-autenticado)).
- **Mitigação**: `Sanctum::authenticateAccessTokensUsing` recusa o token de dono inativo (401); hook de higiene apaga os tokens ao desativar.
- **Teste de regressão**: `tests/Feature/Security/DisabledUserAuthenticationTest.php`.
- **Risco residual**: resolvido na Fase 4.2. `DeactivateUser` (API e admin) apaga tokens e remove as sessões web, e `EnsureUserIsActive` encerra a sessão no próximo request. Com um driver de sessão diferente de `database`, uma reativação feita antes desse request devolveria a sessão antiga; com o driver do projeto, isso não ocorre.

### Custom profiles ignored or divergent authorization

- **Antes**: confirmado. Um perfil customizado com CRUD completo na matriz recebia 404, porque as Policies só conheciam `admin`/`dev` ([FIND-004](../findings/README.md#find-004--duas-fontes-de-autorização-que-não-se-conhecem)); `dev` listava todos os usuários, mas não podia ver nenhum ([FIND-009](../findings/README.md#find-009--perfil-dev-lista-todos-os-usuários-mas-não-pode-ver-nenhum)).
- **Mitigação**: `User::hasPermission()` é a única fonte funcional, usada por middleware, Policies e árvore ([ADR-0008](../architecture/decisions/ADR-0008-layered-authorization-model.md)). `viewAny` e `view` usam a mesma permissão.
- **Teste de regressão**: `tests/Feature/Security/AuthorizationMatrixTest.php`.
- **Risco residual**: o perfil `admin` continua sendo um conceito de código (slug), com todas as permissões implícitas; isso é intencional e documentado.

### Delegated administrator escalates privileges

- **Antes**: não explorável, porque só admin fazia qualquer coisa. Passaria a ser explorável com a delegação da matriz.
- **Mitigação**: quem não é admin não altera os próprios perfis nem a matriz de um perfil que possui, não concede `admin`, não mexe em contas de administrador e só concede perfis e flags que já tem (`User::holdsPermissionsOf`).
- **Teste de regressão**: `tests/Feature/Security/PrivilegeEscalationTest.php`.
- **Risco residual**: um delegado com `permissions.update` pode **revogar** flags de outros perfis customizados, inclusive flags que ele não tem. É sabotagem, não escalação, fica registrada na auditoria e não afeta perfis de sistema.

### Administrative lockout

- **Antes**: confirmado. Havia janela de corrida, admins inativos contavam como restantes e a resposta era 500 ([FIND-006](../findings/README.md#find-006--regra-do-último-administrador-tem-janela-de-corrida-e-resposta-500)); renomear `menus.index` trancava o admin ([FIND-005](../findings/README.md#find-005--menus-são-chaves-de-autorização-sem-proteção-de-sistema)).
- **Mitigação**: invariante "≥ 1 administrador ativo" em transação com `SELECT … FOR UPDATE` no perfil admin, aplicada à remoção de perfil e à exclusão de usuário, respondendo 409. Chave de permissão `menus.key` imutável e separada do `route_name`; menus de sistema não excluíveis; admin com todas as permissões implícitas.
- **Teste de regressão**: `tests/Feature/Security/AdminInvariantTest.php`, `AuthorizationMatrixTest › Stable permission keys`.
- **Risco residual**: a concorrência não tem teste automatizado (limitação do `RefreshDatabase`); o lock foi verificado manualmente contra o PostgreSQL. Desde a Fase 4.2, a desativação de usuário também passa pela invariante (`DeactivateUser`).

### Audit trail not trustworthy

- **Antes**: confirmado. Duas linhas por evento ([FIND-002](../findings/README.md#find-002--listeners-de-auditoria-registrados-em-duplicidade)); CRUD de usuário e tokens sem trilha ([FIND-012](../findings/README.md#find-012--lacunas-de-cobertura-da-auditoria)); ator lido de `auth()` e sem atomicidade ([FIND-013](../findings/README.md#find-013--contexto-de-auditoria-acoplado-ao-processo-http-e-sem-atomicidade)).
- **Mitigação**: um único listener por discovery; eventos com `AuditContext`; evento dentro da transação da operação; auditoria de usuário e tokens.
- **Teste de regressão**: `tests/Feature/Security/AuditIntegrityTest.php`.
- **Risco residual**: login falho e CRUD de perfis/menus continuam sem trilha (adiados, veja [audit.md](audit.md#cobertura)); logs mutáveis ([FIND-014](../findings/README.md#find-014--audit_logs-é-mutável)).

## Autenticação

| Ameaça | Status | Mitigação existente | Teste | Risco residual | Fase |
|---|---|---|---|---|---|
| Brute force em uma conta | ✅ | `VerifyLoginCredentials`, compartilhado por admin e API: 5 / 30 min por identidade + IP e 20 / h por identidade, independente do IP; incremento atômico antes do bcrypt (ADR-0013) | ✅ `LoginThrottleTest` | Bloqueio provocado: com duas ou mais origens, ~20 req/h mantêm uma conta bloqueada até existir MFA; não há alerta, só o evento `Lockout` | P2.5 |
| Credential stuffing (muitos e-mails, um IP) | ✅ | Contador por IP, 100 / h, que não zera no sucesso; IP real via `TRUSTED_PROXIES` | ✅ `keeps limiting an origin…` | Usuários atrás do mesmo NAT dividem a cota; ataque de muitas origens depende do contador por identidade | P2.5 |
| Vazamento de token | ⚠️ | Hash SHA-256 no banco; prefixo `napi_`; expiração de 7 dias; revogação; **abilities aplicadas** | ✅ `TokenAbilityTest` | Um token de login vazado tem o poder do dono até expirar | — |
| Replay de token | ⚠️ | Expiração global de 7 dias; logout revoga todos | ✅ logout | Válido por até 7 dias sem rotação nem vínculo com IP ou dispositivo | Hardening |
| Usuário desativado com token válido | ✅ | Callback de autenticação do Sanctum + limpeza ao desativar | ✅ `DisabledUserAuthenticationTest` | — | — |
| Usuário excluído (soft delete) com token | ✅ | O Sanctum não resolve `tokenable` excluído | ✅ `rejects the token of a soft-deleted user` | Linhas de token órfãs permanecem | — |
| Conta privilegiada troca a senha por token na API | ✅ | `PersonalAccessTokenPolicy::issueViaApi`: login da API e `POST /tokens` recusam quem entra no admin (403); o token nasce em `/admin/tokens` com senha confirmada há ≤ 5 min, validade de até 24 h e exibição única ([FIND-035](../findings/README.md#find-035--conta-privilegiada-troca-a-senha-por-token-na-api)) | ✅ `PrivilegedTokenBoundaryTest`, `Admin/TokenManagementTest` | Conta comum promovida mantém os tokens que já tinha até expirarem (≤ 7 dias); tokens de login anteriores ao T06 expiram no prazo global | P2.5 |
| Token derivado estende a própria validade | ✅ | `IssueAccessToken` limita o `expires_at` à validade efetiva do token de origem ([FIND-036](../findings/README.md#find-036--token-derivado-pode-viver-mais-que-o-token-de-origem)) | ✅ `PrivilegedTokenBoundaryTest` | — | P2.5 |
| Credencial de demonstração conhecida pelo código-fonte | ✅ | `UserSeeder` só roda em `local` e `testing`, exige segredo privado e não possui fallback; `napi:bootstrap-admin` cria somente o primeiro administrador real e nunca rotaciona uma conta existente ([FIND-038](../findings/README.md#find-038--seeder-cria-administrador-com-senha-conhecida)) | ✅ `DatabaseSeederTest`, `TestCredentialsTest`, `BootstrapAdministratorCommandTest` | O segredo inicial fica visível a administradores do runtime enquanto estiver configurado; deve ser removido do Portainer após o primeiro login | Deploy |
| Enumeração de usuários pelo login | ✅ | Mesma resposta para e-mail inexistente, conta inativa e senha errada; `Timebox` de 200 ms do guard; sem `exists:users` | ✅ `gives the same answer and the same wait…` | O `/admin/login` ainda diz "sem acesso à área" para credenciais válidas sem permissão (não revela nada além do que a senha certa já revela) | P2.5 |

## Autorização

| Ameaça | Status | Mitigação existente | Teste | Risco residual | Fase |
|---|---|---|---|---|---|
| Auto-escalação (atribuir perfis a si) | ✅ | `users.update` + `assignProfiles` (não-admin não altera a si) | ✅ | — | — |
| Escalação por delegação (conceder mais do que tem) | ✅ | `holdsPermissionsOf` em `assignProfiles` e `syncMenus` | ✅ | Revogação por delegado (veja acima) | — |
| Escalação via matriz (dar permissão ao próprio perfil) | ✅ | `permissions.update` + `syncMenus` bloqueia o perfil do próprio ator | ✅ | — | — |
| IDOR em `GET /users/{id}` | ✅ | `UserPolicy::view` + 404 | ✅ | — | — |
| Exposição via listagem | ✅ | `viewAny` e `view` exigem `users.view`; `dev` só autoatendimento | ✅ `limits dev to self-service` | — | — |
| IDOR em tokens | ✅ | Consulta escopada no dono; 404 para token alheio | ✅ | — | — |
| Mass assignment: propriedade protegida, controlada pelo cliente, aceita por uma operação de atualização ampla demais | ✅ | Contrato explícito por operação: `validated()` e DTOs que só carregam os campos da operação; `#[Fillable]`; `shouldBeStrict()` fora de produção. O [laboratório](mass-assignment.md) demonstra a falha e o controle | ✅ `is_system` via HTTP, `ignores privileged fields in the payload` | Em produção, atributos não fillable são descartados em silêncio. `$fillable` é por model, não por operação: `User` aceita `is_active`, e quem o protege na edição é o DTO | — |
| Bypass por rota nova sem controle | ⚠️ | `token.ability` cobre todo o grupo autenticado por padrão; permissão funcional ainda é declarada por rota | ❌ | Uma rota nova sem `permission:` e sem Policy fica acessível a qualquer autenticado; não há teste que varra as rotas | Fase 5 |
| Confiança indevida na interface (menu oculto) | ✅ | A árvore é projeção da camada funcional e filtra filhos e inativos | ✅ `MenuTreeTest` | — | — |
| Adulteração de perfis de sistema | ✅ | Só o Administrador gerencia perfis `is_system` (revisão da Fase 4.4); `is_system` só aceito na entrada dele; perfil `admin` com identificador fixo, sempre de sistema, sem matriz e nunca excluído | ✅ `keeps system profiles out of reach of everyone but the administrator`, `keeps the identifier of the administrator profile…`, `keeps system profiles out of reach of delegates` | Uma conta de Administrador comprometida pode desproteger perfis de sistema; a ação fica em `profile_updated` (`fields: is_system`) | — |
| Lockout administrativo via perfis | ✅ | INV-07, INV-08 (lock + ativos), INV-04 | ✅ | Concorrência verificada manualmente | — |
| Lockout administrativo via menus | ✅ | `key` imutável; menu de sistema só excluído pelo Administrador, que mantém as permissões implícitas; `MenuSeeder` recria o menu | ✅ `lets only the administrator delete a system menu, until the seeder brings it back` | Enquanto o menu não volta, perfis personalizados perdem a área, e as linhas de matriz não voltam com ele | — |
| Escopo excessivo de token | ✅ | `EnsureTokenAbility` + emissão só de subconjuntos | ✅ | — | — |

## Tenancy (P1)

| Ameaça | Status | Mitigação | Risco residual |
|---|---|---|---|
| Cross-tenant IDOR por troca de ULID | ✅ | contexto da rota + membership + permission + Policy; testes com token válido | — |
| Tenant context tampering | ✅ | id só identifica; nunca autoriza | — |
| Membership privilege escalation | ✅ | `members.manage`, papel encapsulado e CHECK no banco | roles fixas até surgir demanda real |
| Organization sem owner | ✅ | lock da Organization + recontagem transacional, inclusive no lifecycle global do User | concorrência coberta pelo protocolo de lock, sem teste paralelo |
| Stale context | ✅ | middleware limpa `OrganizationContext` em `finally` | — |
| Tenant leakage em jobs | ⚠️ | ADR-0011 exige organization id explícito e contexto novo | P1 ainda não tem job tenant-aware |
| Tenant leakage em auditoria | ✅ | `audit_logs.organization_id`, índice e eventos com contexto | retenção ainda não definida |

O administrador global não recebe bypass de tenant. Scoped binding reduz a
superfície de recurso aninhado, mas a Policy reconfirma Organization e
membership.

## Tenancy (P2): árvore de projetos

Auditoria adversarial do P2-T05 sobre Project → Application → Environment
([ADR-0012](../architecture/decisions/ADR-0012-project-tree-tenant-integrity.md)).
Testes transversais em `tests/Feature/Security/ProjectTreeSecurityTest.php`.

| Ameaça | Status | Mitigação | Teste | Risco residual |
|---|---|---|---|---|
| Filho de um tenant apontando para pai de outro | ✅ | FK composta `(organization_id, parent_id)` em toda a árvore, também para criador e responsável | `*IntegrityTest` (SQL direto) | — |
| Reatribuição de tenant ou pai depois do INSERT | ✅ | trigger `napi_prevent_tenant_reassignment()` | `*IntegrityTest` | superusuário do banco pode remover o trigger |
| IDOR entre recursos da mesma organização | ✅ | scoped binding em cadeia + Policy reconfirma a cadeia | por slice; `scopes every nested tenant binding to its parent` | — |
| Usuário de duas organizações mistura ids numa URL | ✅ | binding limitado à organização da rota (404); sem ele a Policy ainda nega (403, verificado por mutação) | `mixes their resources in one URL` | — |
| Papel de outra organização aplicado no tenant da rota | ✅ | `hasPermission()` consulta a membership da organização da rota | `applies the role of the organization in the URL` | — |
| Não-membro, membership desativada ou admin global | ✅ | contexto + membership ativa + permission | matriz sobre **todas** as rotas `organizations.projects.*` | — |
| Mass assignment de tenant, pai, criador ou `archived_at` | ✅ | campos fora de `#[Fillable]`; DTOs com `Arr::only` | `ignores tenant, parent, creator and lifecycle fields sent to PATCH` (9 casos) e payload do POST por slice | — |
| ID malformado na URL | ✅ | binding por ULID com parâmetros ligados | `returns 404 for malformed or unknown ids` | — |
| Escalada via arquivamento | ✅ | `*.archive` × `*.archive_own` + criador do Project na Policy; responsável não arquiva | por slice | — |
| Exclusão destrutiva | ✅ | sem rota DELETE; FKs `restrict` | `never deletes records of the project tree` | — |
| Escrita sem trilha ou trilha sem escrita | ✅ | evento síncrono dentro da transação da Action | as 12 operações: 1 linha exata e rollback quando a trilha falha | — |
| Escopo autorizado vazando em logs | ✅ | `environment_updated` registra só nomes de campos; `assessment_started` nunca grava o texto, mas o SHA-256 sem sal (algoritmo v2) do escopo, da referência, do responsável e da janela de execução | `EnvironmentTest` | o digest sem sal confirma texto adivinhável offline. Hoje não há leitura da auditoria (audit.md, "Proteção dos próprios logs"); qualquer leitura ou exportação futura (P8) tem de exigir `assessments.view` na mesma organização, ou omitir o campo |
| Escrita concorrente com arquivamento do ancestral | ⚠️ | ancestrais `FOR SHARE` de cima para baixo, linha alterada `FOR UPDATE` | sem teste paralelo (como no P1) | protocolo de lock verificado por revisão, não por teste |
| Abuso de volume nas rotas novas | ✅ | `throttle:authenticated` (120 / min por usuário) e corpo até 64 KB em todas as rotas (P2.5-T02 e T03), exceto o import OpenAPI: 2 MB depois da autenticação e das cotas `api-imports`, YAML até 512 KB e teto de nós contra "billion laughs" (P3-T04) | `LoginThrottleTest`, `InputLimitsTest`, `RouteCoverageTest` | FIND-016 resolvido no P2.5 |

## Entrada

| Ameaça | Status | Mitigação existente | Teste | Risco residual | Fase |
|---|---|---|---|---|---|
| Campos inesperados | ✅ | Só `validated()` é persistido; `key` `prohibited` na atualização de menu | ✅ parcial | — | — |
| SQL injection | ✅ | Eloquent com bindings; a coluna `can_{ação}` é lida pelo model a partir de uma lista fechada (`MenuProfile::ACTIONS`) | ❌ | — | — |
| Rota fora dos limites de entrada | ✅ | `RouteCoverageTest` exige `LimitRequestBodySize` e `RejectInvalidUtf8` antes do binding em toda rota (exceto `/up` e as de desenvolvimento do Boost); `storage/{path}` do esqueleto do Laravel desligado ([FIND-037](../findings/README.md#find-037--rotas-de-storage-fora-dos-limites-de-entrada)) | ✅ `runs the body and UTF-8 limits on every route…` | — | P2.5 |
| Codificação inválida (bytes fora do UTF-8 e caractere NUL) | ✅ | `RejectInvalidUtf8` nos grupos `api` e `web`, antes de binding e validação: query, formulário (chaves e valores, recursivo) e JSON → 400, e NUL também ([FIND-043](../findings/README.md#find-043--caractere-nul-trunca-textos-e-derruba-a-auditoria-da-recusa)); path pelo `ValidatePathEncoding` do Laravel ([FIND-026](../findings/README.md#find-026--bytes-inválidos-em-utf-8-num-formulário-viram-erro-500)) | ✅ `MalformedInputTest`, verificado também com servidor real | Headers e nomes de arquivo enviados não são conferidos; nenhum é persistido hoje | P2.5 |
| Referências inválidas | ✅ | `exists:` em `profile_ids.*` e `parent_id`; chaves de `permissions` validadas contra `menus`; pai de menu não pode ser o próprio menu nem descendente, e CHECK no banco para o caso direto (Fase 4.4) | ✅ `rejects unknown menu ids…`, `MenuManagementTest › Hierarchy` | Ciclos longos dependem da validação; um CHECK não vê outras linhas ([FIND-019](../findings/README.md#find-019--menu-pode-ser-pai-de-si-mesmo)) | — |
| Dados excessivos | ✅ | Corpo até 64 KB nos grupos `api` e `web`, inclusive sem `Content-Length` (413, `LimitRequestBodySize`); `max:` em strings, e-mails e senhas (255); listas com teto do domínio: `profile_ids` 50, `abilities` 3, `permissions` 200; paginação fixa (15), inclusive `GET /tokens` ([FIND-031](../findings/README.md#find-031--listas-e-senhas-sem-limite-de-tamanho-na-validação), [FIND-032](../findings/README.md#find-032--tokens-por-usuário-sem-teto-e-listagem-sem-paginação)) | ✅ `InputLimitsTest` | Corpo multipart enviado em chunks depende dos limites do PHP e do servidor web; teto de tokens ativos por usuário adiado | P2.5 |

## API

| Ameaça | Status | Mitigação existente | Teste | Risco residual | Fase |
|---|---|---|---|---|---|
| Ausência de rate limit | ✅ | `throttle:authenticated`, 120 / min por usuário, em toda rota autenticada da API e do admin | ✅ `LoginThrottleTest`, `RouteCoverageTest` | A corrida do `throttle` padrão deixa um usuário passar da cota pelas próprias requisições simultâneas (aceito, ADR-0013 item 20) | P2.5 |
| Enumeração de recursos | ✅ | ULIDs; 404 uniforme para "sem permissão funcional" e "inexistente" | ✅ | Tokens usam `bigint`, mas com escopo no dono | — |
| Exposição excessiva | ✅ | Resources com lista explícita de campos; `password` oculto; `user_details` não exposto; listagem e árvore filtradas | ✅ | — | — |
| Respostas inconsistentes | ⚠️ | 404 funcional, 403 contextual/ability, 409 invariante | ✅ | Controllers ainda negam `index`/`show` à mão; envelope de resposta divergente ([FIND-020](../findings/README.md#find-020--respostas-de-autorização-e-de-tokens-inconsistentes)) | Hardening |
| Vazamento de detalhes em erro | ✅ | Regras de negócio conhecidas viram 409/422; `LastActiveAdministratorException` fora do report | ✅ | — | — |

## Auditoria

| Ameaça | Status | Mitigação existente | Teste | Risco residual | Fase |
|---|---|---|---|---|---|
| Ações sem trilha | ⚠️ | Login, logout, usuário (criar/alterar/excluir), atribuição de perfis, matriz, tokens | ✅ | Login falho e CRUD de perfis/menus adiados ([audit.md](audit.md#cobertura)) | Fase 5 |
| Metadados insuficientes | ⚠️ | Ator, IP e UA em todos os eventos; `subject_type` em FQCN | ✅ | Sem estado anterior em `meta` | Fase 5 |
| Registros duplicados | ✅ | Um único registro de listener (discovery) | ✅ `count() === 1` | — | — |
| Trilha sem a operação, ou operação sem trilha | ✅ | Evento síncrono dentro da transação | ✅ `leaves no audit trail for a rejected change` | — | — |
| Informação sensível no log | ✅ | Sem senhas ou tokens em `meta`; `user_updated` só com nomes de campos | ✅ | IP/UA sem política de retenção (LGPD) | Hardening |
| Alteração dos próprios logs | ✅ | Model recusa update/delete; trigger PostgreSQL bloqueia bypass | ✅ `OrganizationTest` | Superusuário do banco pode remover o trigger; sem hash chaining | — |

## Dados pessoais

| Ameaça | Status | Mitigação existente | Teste | Risco residual | Fase |
|---|---|---|---|---|---|
| Reversão de CPF | ❌ | CPF guardado como SHA-256 | ❌ | SHA-256 sem salt em um espaço de ~10⁹ valores é reversível por força bruta ([FIND-008](../findings/README.md#find-008--hash-de-cpf-é-reversível-por-força-bruta)) | Hardening |

## Security Lab

O laboratório ([ADR-0010](../architecture/decisions/ADR-0010-controlled-security-lab.md))
é o único lugar do NAPI com **código inseguro de propósito**. A ameaça que ele
introduz é o próprio comportamento vulnerável sair da fronteira do
laboratório.

| Ameaça | Status | Mitigação existente | Teste | Risco residual | Fase |
|---|---|---|---|---|---|
| Comportamento vulnerável alcançável por URL | ✅ | Não existe rota que devolva um recurso por identificador nem que grave um payload num model; a leitura e a escrita inseguras só rodam dentro de `RunIdorTest` e `RunMassAssignmentTest` | ✅ `has no route that serves a lab resource by its identifier`, `keeps the Security Lab out of the API and of public routes` | Uma rota nova com parâmetro sob `admin/security` quebra o teste, não a produção | — |
| Laboratório ativo num ambiente onde não deveria | ✅ | `SECURITY_LAB_ENABLED` é `false` por padrão; desligado, rotas dão 404, o menu some, o caso de uso e o seeder recusam | ✅ `Security Lab feature flag` (inclusive para `admin`) | Ligar a flag em produção é decisão de quem opera; o código não impede | — |
| Cenário vulnerável lê dados reais | ✅ | Alvo só pode ser `security_lab_resources`: validação do formulário e FK em `security_test_runs` | ✅ `rejects a record of a real table as the target`, `cannot store a run whose target is not a synthetic resource` | — | — |
| Atribuição ampla de propósito sai da fronteira do laboratório e altera dados reais (Fase 5.2) | ✅ | A escrita insegura só existe em `RunMassAssignmentTest`, sobre `SecurityLabResource`; o payload só aceita `name` e `is_approved` (`array:name,is_approved`); nenhum model real teve `$fillable` alterado e nada chama `Model::unguard()` | ✅ `rejects a property that is not part of the experiment`, `rejects a record of a real table as the target`, `does not unguard the models to make the vulnerable write work` | `owner_user_id` também é fillable no model sintético; quem o barra é a validação do payload, não o model | — |
| Escrita do teste contamina o estado sintético e distorce as execuções seguintes (Fase 5.2) | ✅ | A escrita roda numa transação sempre desfeita, inclusive quando o banco a recusa | ✅ `leaves the synthetic document as it was`, `gives the same answers whatever ran before`, `stores the run and restores the document when the database refuses the write` | — | — |
| Operator simula uma conta real e vê o que ela vê | ✅ | Actor precisa ser dono de um recurso sintético (persona); usuários reais não são listados nem aceitos | ✅ `rejects a real account as the actor`, `lists only lab personas as actors` | — | — |
| Actor assume a sessão do operator | ✅ | `Gate::forUser()` avalia a Policy para o actor; nenhum `Auth::login()` | ✅ `keeps the session with the operator after the run` | — | — |
| Persona usada como conta de acesso | ✅ | Inativa, sem perfil, senha aleatória desconhecida, e-mail `.invalid` | ✅ `creates personas that cannot sign in` | Um administrador pode ativá-la pela área de usuários; continuaria sem perfil e sem acesso ao admin ([FIND-024](../findings/README.md#find-024--personas-do-security-lab-são-contas-administráveis)) | Hardening |
| `?run=` manipulado para ler o que não devia ou quebrar a página (Fase 5.2) | ✅ | O parâmetro só seleciona uma execução do teste da página, entre as que o histórico já lista para quem tem `security-lab.view` (não há posse por execução); id inexistente, texto qualquer ou lista deixam o painel vazio | ✅ `shows no result for a run it cannot open`, `opens a past run in the result panel when it is picked in the history` | Reabrir uma execução EXPOSED do IDOR mostra de novo o conteúdo do documento sintético, a quem tem só `view`. O conteúdo é fictício | — |
| Usuário sem permissão executa testes | ✅ | `security-lab.view` e `security-lab.create` pela matriz; 404 sem a permissão | ✅ `Security Lab access` | — | — |
| Execução sem responsável | ✅ | `security_test_executed` em `audit_logs`, na mesma transação da execução, com o operator real | ✅ `audits the run once, under the operator` | — | — |
| Falha técnica lida como "protegido" | ✅ | Erro vira `error` + `inconclusive`; CHECK constraints recusam outra combinação | ✅ `records a technical failure as inconclusive, never as protected`, `cannot store a failed run that claims a security result` | — | — |
| Dado sensível no histórico | ✅ | A execução guarda só identificadores; o conteúdo exibido é sintético e não é copiado para o registro nem para a auditoria. No Mass Assignment, `result_context` guarda nomes de propriedades e o estado de `name` e `is_approved` | ✅ `never repeats the disclosed content in the history` | Histórico sem política de retenção. O novo nome é texto livre do operator (até 100 caracteres) e fica no registro | Hardening |
| XSS pelos nomes de recursos e pelo nome enviado no payload | ✅ | Blade escapa toda saída | ✅ `escapes the names it renders`, `escapes the name sent in the payload` | — | — |
| Resultado de um teste exibido na página de outro (Fase 5.2) | ✅ | Histórico e resultado (recém-executado ou aberto por `?run=`) são consultados por `test_key` | ✅ `keeps each test with its own history and its own result`, `does not open a run of another test through the URL` | — ([FIND-025](../findings/README.md#find-025--resultado-da-última-execução-não-era-filtrado-por-teste)) | — |
