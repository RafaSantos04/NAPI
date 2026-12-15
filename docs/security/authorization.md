# Autorização

[← Segurança](README.md) · [ADR-0008](../architecture/decisions/ADR-0008-layered-authorization-model.md) · [IAM](../modules/iam.md)

> **Fase 3.2.** O modelo abaixo substitui os "três portões com interseção"
> da Fase 3, em que a matriz e as Policies eram fontes independentes
> ([FIND-004](../findings/README.md#find-004--duas-fontes-de-autorização-que-não-se-conhecem)).
> A decisão está no [ADR-0008](../architecture/decisions/ADR-0008-layered-authorization-model.md),
> que supersede o ADR-0004 e o ADR-0006.

## Camadas, cada uma com uma pergunta

```mermaid
flowchart TD
    R[Requisição] --> A{1. auth:sanctum<br/>token válido e dono ativo?}
    A -- não --> X401[401]
    A --> T{2. token.ability<br/>o token pode este método?}
    T -- não --> X403a[403 Invalid ability]
    T --> M{3. permission:key.ação<br/>o perfil tem a permissão funcional?}
    M -- não --> X404[404]
    M --> P{4. Policy<br/>regra contextual da instância?}
    P -- não --> X403b[404 em index/show<br/>403 nos demais]
    P --> D{5. Invariante de domínio<br/>o estado continua válido?}
    D -- não --> X409[409]
    D --> OK[executa + auditoria na mesma transação]
```

| # | Camada | Pergunta | Fonte | Onde |
|---|---|---|---|---|
| 1 | Autenticação | Quem é, e a conta está ativa? | `personal_access_tokens` + `users.is_active` | `auth:sanctum` + `Sanctum::authenticateAccessTokensUsing` |
| 2 | Capacidade do token | Este token pode fazer este tipo de operação? | abilities do token | `EnsureTokenAbility` (`token.ability`) |
| 3 | Permissão funcional | O perfil pode fazer a ação nesta área? | **dados**: `menu_profiles` × `menus.key` | `User::hasPermission()`, via `CheckPermission` e Policies |
| 4 | Regra contextual | Pode, **neste recurso**? | código | `app/Policies/*` |
| 5 | Invariante de domínio | O sistema continua num estado válido? | código + lock no banco | `EnsureActiveAdministratorRemains` |

Cada camada só **restringe**. Nenhuma concede o que outra negou:

- um token `write` não torna o usuário admin, e um admin com token `read`
  não executa mutação (camadas 2 e 3 são independentes);
- a matriz não substitui a Policy: quem tem `users.delete` ainda não exclui
  a si mesmo nem um administrador (camada 4);
- nem o admin passa pela invariante: o último administrador ativo não perde
  o perfil (camada 5).

## Camada 2: abilities do token

O contrato continua sendo `read`, `write` e `delete`, e o middleware deriva a
ability do método HTTP:

| Método | Ability exigida |
|---|---|
| `GET`, `HEAD`, `OPTIONS` | `read` |
| `POST`, `PUT`, `PATCH` | `write` |
| `DELETE` | `delete` |

O middleware é aplicado ao grupo autenticado inteiro, então uma rota nova
fica coberta por padrão, sem exceções. O login emite `read`, `write` e
`delete`. `POST /tokens` só aceita abilities que o token atual também tem,
o que impede que um token `read` vazado emita para si um token `write`.

Requisições autenticadas por sessão (`actingAs()` nos testes) carregam um
`TransientToken`, que o Sanctum trata como detentor de todas as abilities.
Como `statefulApi()` não está ativo, isso não é alcançável pela API hoje.

## Camada 3: permissões funcionais

Uma permissão é `{menu.key}.{ação}`, com ação em `view`, `create`, `update`
ou `delete` (as colunas `can_*` de `menu_profiles`). `menus.key` é estável:
obrigatória na criação, **proibida** na atualização e distinta do
`route_name` de navegação ([FIND-005](../findings/README.md#find-005--menus-são-chaves-de-autorização-sem-proteção-de-sistema)).

```php
$user->hasPermission('users.update'); // única resposta funcional do sistema
```

Desde P1 a mesma entrada aceita contexto organizacional explícito:

```php
$user->hasPermission('members.manage', $organization);
```

Sem Organization, a decisão continua na matriz global. Com Organization,
uma membership ativa concede o catálogo fechado de capacidades do papel
(`owner`, `manager` ou `member`, desde o P2). Não existe fallback:
administrador global sem membership é negado no tenant, e o perfil global
`admin` não concede nada dentro de uma organização.

| Papel | Organização e membros | Árvore de projetos (P2) e especificações de API (P3) |
|---|---|---|
| `owner` | ver, alterar, gerir membros | tudo, inclusive arquivar qualquer item |
| `manager` | ver | tudo, inclusive arquivar qualquer item |
| `member` | ver | ver, criar, alterar; arquivar só a árvore de um Project que criou (`*.archive_own`, regra da Policy) |

A matriz completa das 30 permissions está em
`tests/Unit/Domain/Tenancy/Enums/OrganizationRoleTest.php` e no
[ADR-0012](../architecture/decisions/ADR-0012-project-tree-tenant-integrity.md). No P3 entram
`api_specifications.*` (ADR-0014), com `import` separado de `update`. O
catálogo é fixo em código (`OrganizationRole::grants()`, ADR-0011): o owner
escolhe o papel de cada membro, não permissões individuais.

- **Admin**: o perfil de sistema `admin` detém todas as permissões
  funcionais, inclusive de chaves criadas depois do seed. A matriz dele não
  é editável (perfil `is_system`), então não há como o admin perder acesso
  por dados.
- **Demais perfis**: a união das flags de todos os perfis do usuário.
- **Fail closed**: formato inválido, ação desconhecida ou chave inexistente
  resultam em `false`.
- `menus.is_active` é estado de navegação e **não** afeta a autorização.
- Os dados são carregados uma vez por instância (`loadMissing('profiles.menus')`).

| Rotas | Permissão |
|---|---|
| `GET /users`, `GET /users/{id}` | `users.view` |
| `POST /users` | `users.create` |
| `PUT /users/{id}`, `PUT /users/{id}/profiles`, `POST /users/{id}/deactivate`, `POST /users/{id}/activate` | `users.update` |
| `DELETE /users/{id}` | `users.delete` |
| `profiles.*` | `profiles.{ação}` |
| `PUT /profiles/{id}/menus` | `permissions.update` |
| `menus.*` | `menus.{ação}` |
| `GET /menus/tree`, `auth.*`, `tokens.*` | nenhuma (só camadas 1 e 2) |
| `/admin/profiles`, `/admin/profiles/{id}` (Fase 4.3); criar, editar e excluir | `profiles.{ação}` |
| `PUT /admin/profiles/{id}/permissions` (Fase 4.3), `PUT /admin/menus/{id}/permissions` (Fase 4.4) | `permissions.update` |
| `/admin/menus`, `/admin/menus/{id}` (Fase 4.4); criar, editar e excluir | `menus.{ação}` |
| `/admin/security`, `/admin/security/idor`, `/admin/security/mass-assignment` (só admin, Fases 5.1 e 5.2) | `security-lab.view` |
| `POST /admin/security/idor/run`, `POST /admin/security/mass-assignment/run` (só admin, Fases 5.1 e 5.2) | `security-lab.create` |
| `GET /organizations/{organization}` | `organizations.view` contextual |
| `PATCH /organizations/{organization}` | `organizations.update` contextual |
| `GET /organizations/{organization}/members` | `members.view` contextual |
| mutações em `/organizations/{organization}/members` | `members.manage` contextual |
| `GET .../projects`, `GET .../projects/{project}` (P2) | `projects.view` contextual |
| `POST .../projects` (P2) | `projects.create` contextual |
| `PATCH .../projects/{project}` (P2) | `projects.update` contextual |
| `POST .../projects/{project}/archive`, `.../restore` (P2) | `projects.archive_own` contextual (todo papel que arquiva algo a possui); a Policy decide o alcance |
| `GET`, `POST`, `PATCH .../projects/{project}/applications[/{application}]` (P2) | `applications.view`, `applications.create`, `applications.update` contextuais |
| `POST .../applications/{application}/archive`, `.../restore` (P2) | `applications.archive_own` contextual; a Policy decide o alcance |
| `GET`, `POST`, `PATCH .../applications/{application}/environments[/{environment}]` (P2) | `environments.view`, `environments.create`, `environments.update` contextuais |
| `POST .../environments/{environment}/archive`, `.../restore` (P2) | `environments.archive_own` contextual; a Policy decide o alcance |
| `GET`, `POST .../applications/{application}/api-specifications`; `GET`, `PATCH .../api-specifications/{apiSpecification}` (P3) | `api_specifications.view`, `api_specifications.create`, `api_specifications.update` contextuais |
| `POST .../api-specifications/{apiSpecification}/archive`, `.../restore` (P3) | `api_specifications.archive_own` contextual; a Policy decide o alcance |
| `GET .../api-specifications/{apiSpecification}/versions[/{version}]` (P3-T04) e `.../versions/{version}/endpoints` (P3-T05) | `api_specifications.view` contextual |
| `POST .../environments/{environment}/assessments`; `GET`, `PATCH .../assessments[/{assessment}]` (P4-T04) | `assessments.create`, `assessments.view`, `assessments.update` contextuais |
| `POST .../assessments/{assessment}/cancel` (P4-T04) | `assessments.cancel_own` contextual (todo papel a possui); a Policy decide o alcance. Não há rota de `start` nem de `complete` |
| `POST .../api-specifications/{apiSpecification}/versions` (P3-T04) | `api_specifications.import` contextual, separado de `update` (ADR-0014, decisão 19) |

Perfis padrão:

| Perfil | Permissões funcionais |
|---|---|
| `admin` | todas (implícito) |
| `dev` | nenhuma: autoatendimento por `/auth/me` e `/tokens` |
| `viewer` | nenhuma |
| customizado | exatamente as flags da matriz |

## Camada 4: regras contextuais nas Policies

As Policies perguntam `hasPermission()` para a parte funcional e acrescentam
apenas o que depende da instância ou do ator:

| Policy | Regra contextual |
|---|---|
| `UserPolicy::view`/`viewAny` | nenhuma: as duas usam `users.view` e nunca divergem ([FIND-009](../findings/README.md#find-009--perfil-dev-lista-todos-os-usuários-mas-não-pode-ver-nenhum)) |
| `UserPolicy::update` | só admin altera conta de administrador |
| `UserPolicy::delete` | nunca a si mesmo; só admin exclui administrador |
| `UserPolicy::deactivate` | nunca a si mesmo; só admin desativa administrador (Fase 4.2) |
| `UserPolicy::activate` | só admin reativa administrador (Fase 4.2) |
| `UserPolicy::assignProfiles` | admin: livre (a invariante protege o último). Os demais não alteram os próprios perfis, não mexem em administrador e não adicionam nem removem perfil com permissão que não têm |
| `ProfilePolicy::update/delete` | perfil `is_system` só para o Administrador (revisão da Fase 4.4); `delete` também sem usuários, o que mantém o perfil `admin` |
| `ProfilePolicy::syncMenus` | perfil `admin` nunca (permissões implícitas); perfil `is_system` só para o Administrador. Os demais não editam a matriz de um perfil que possuem e não concedem flags que não têm |
| `MenuPolicy::delete` | menu com filhos não é excluído; menu `is_system`, só pelo Administrador (revisão da Fase 4.4) |
| `SecurityTestRunPolicy::viewAny`/`create` | nenhuma: `security-lab.view` e `security-lab.create` (Fase 5.1). Vale para todos os testes do laboratório |
| `SecurityLabResourcePolicy::view` | só o dono do recurso sintético, sem exceção para `admin`. É o controle que o [teste IDOR](idor.md) demonstra, avaliado para o actor com `Gate::forUser()` |
| `OrganizationPolicy` | membership ativa no tenant; owner altera, manager e member só leem |
| `OrganizationMembershipPolicy` | parent Organization explícita e `members.view|manage`; scoped binding não substitui a Policy |
| `ProjectPolicy` (P2) | project da Organization da rota; `archive`/`restore`: `projects.archive` alcança qualquer project, `projects.archive_own` só o criado pela membership do usuário (403 nos demais) |
| `ApplicationPolicy` (P2) | reconfirma a cadeia application → project → Organization sem depender do binding; `archive`/`restore`: `applications.archive` alcança qualquer application, `applications.archive_own` só as de um project criado pela membership do usuário |
| `EnvironmentPolicy` (P2) | reconfirma environment → application → project → Organization; `archive`/`restore` como em applications, pelo criador do project ancestral; ser o responsável do environment não concede arquivamento |
| `AssessmentPolicy` (P4-T04) | `cancel`: `assessments.cancel` alcança qualquer assessment, `assessments.cancel_own` só o criado pela membership do usuário (403 nos demais); nas rotas rasas, o assessment pertence à Organization da rota, como na `ApiSpecificationPolicy`; `create` reconfirma environment → application → project → Organization |
| `ApiSpecificationPolicy` (P3) | listar e criar reconfirmam application → project → Organization; nas rotas rasas, a especificação pertence à Organization da rota; `archive`/`restore` pelo criador do project ancestral, como no P2 |

## Contexto organizacional (P1)

`{organization}` na rota identifica o tenant pedido. Depois do binding,
`ResolveOrganizationContext` estabelece um `OrganizationContext` scoped e o
limpa em `finally`. `CheckPermission` passa esse contexto a
`User::hasPermission()`. O id vindo do cliente nunca concede acesso.

O fluxo tenant-aware é autenticação → ability → contexto → membership →
permission → Policy → Action/invariante. O Blade `/admin` continua global;
não há tenant guardado em sessão, User ou token.

## Anti privilege escalation

| Vetor | Barreira | Teste |
|---|---|---|
| Token `read` executa mutação | camada 2 | `TokenAbilityTest` |
| Token cria token mais poderoso | `TokenStoreRequest::authorize` | `TokenAbilityTest` |
| Usuário se atribui perfil privilegiado | `UserPolicy::assignProfiles` | `PrivilegeEscalationTest` |
| Não-admin concede `admin` ou perfil acima do próprio | `User::holdsPermissionsOf` | `PrivilegeEscalationTest` |
| Não-admin rebaixa ou edita um administrador | `UserPolicy::mayManage` | `PrivilegeEscalationTest` |
| Delegado edita a matriz do próprio perfil | `ProfilePolicy::syncMenus` | `PrivilegeEscalationTest` |
| Delegado concede flag que não tem | `ProfilePolicy::syncMenus` | `PrivilegeEscalationTest` |
| Renomear/excluir menu-chave bloqueia a API | `key` imutável + `is_system` | `AuthorizationMatrixTest` |

## Área administrativa (Blade)

Desde a [Fase 4.2](../phases/phase-04-2-user-management.md), a área
administrativa é um segundo adapter das mesmas camadas. Nada foi duplicado: a
permissão funcional usa o mesmo `CheckPermission`, as autorizações de escrita
usam as mesmas Policies (os FormRequests web estendem os da API) e as regras
de negócio estão nas mesmas Actions.

| # | Camada | API (Bearer) | Admin (sessão `web`) |
|---|---|---|---|
| 1 | Autenticação | token válido + dono ativo → 401 | sessão + `EnsureUserIsActive` → redirect para `/admin` |
| 1b | Entrada na área | — | `admin.access` (`EnsureUserCanAccessAdmin`): ao menos uma seção visível em `AdminNavigation`. Sem isso, o login é recusado e uma sessão existente é encerrada |
| 2 | Capacidade do token | `token.ability` → 403 | não se aplica (sessão não tem abilities); CSRF em toda mutação |
| 3 | Permissão funcional | `permission:` → 404 JSON | o mesmo `permission:` → página 404 |
| 4 | Regra contextual | Policy → 403 | a mesma Policy → 403 |
| 5 | Invariante | `LastActiveAdministratorException` → 409 | a mesma exceção → redirect de volta com mensagem |

**Quem entra.** Não existe flag nem permission key de "admin". Uma seção da
navegação aparece quando a Policy dela permite (`Usuários` ↔
`UserPolicy::viewAny` ↔ `users.view`), e o usuário entra quando ao menos uma
aparece. Por isso o `admin` entra e o `dev` e o `viewer` não, e um perfil
customizado com `users.view` entra. Permissões de áreas que ainda não têm
tela (por exemplo, só `audit-logs.*`) não dão entrada, porque não haveria
nada a usar. Quando novas seções são criadas, elas passam a contar
automaticamente: desde as Fases 4.3 e 4.4, `Perfis` (`profiles.view`) e
`Menus` (`menus.view`) também dão entrada.

**Perfis, matriz e menus (Fases 4.3 e 4.4).** As telas usam as mesmas
requests, Policies e Actions da API. A matriz é salva com
`permissions.update` e `ProfilePolicy::syncMenus`, que continua aplicando a
anti-escalação: perfil de sistema só para o Administrador, ninguém além dele
edita a matriz de um perfil que tem, e ninguém concede flag que não tem. A
página pergunta à mesma Policy se a matriz atual poderia ser salva pelo ator
e, se não, mostra só leitura. Desabilitar as células que o ator não tem é
aviso, não controle. O painel de perfis no editar menu é a mesma matriz
vista pelo menu: cada perfil alterado passa por `ProfilePolicy::syncMenus`
com a matriz que teria, numa transação só. A exclusão de perfil com usuários e de menu com
submenus é recusada pela Policy (403) e reconferida na Action com a linha
travada (409 na API, mensagem no admin).

**Security Lab (Fase 5.1).** A seção `Segurança` segue a mesma regra
(`SecurityTestRunPolicy::viewAny` ↔ `security-lab.view`) e tem uma camada a
mais, a feature flag: com `SECURITY_LAB_ENABLED=false` a seção não existe, as
rotas respondem 404 (middleware `security.lab`) e a permissão do laboratório
não conta como acesso ao admin. Executar um teste usa a ação `create` da
matriz. Veja [security.md](../modules/security.md#fronteiras).

**Objeto × propriedade (Fase 5.2).** Uma Policy responde se o ator pode
agir sobre **este objeto**. Ela não responde quais **propriedades** uma
operação pode alterar: isso é o contrato de entrada da operação
(`validated()`, DTO), descrito em [mass-assignment.md](mass-assignment.md) e
garantido no IAM pela [INV-11](security-policies.md#inv-11--entrada-do-cliente-não-define-atributos-de-autorização).
A Policy do laboratório (`SecurityTestRunPolicy`) continua decidindo só quem
opera o laboratório.

**Esconder link não é autorizar.** A navegação e os botões usam `@can` com as
mesmas abilities, mas cada rota mantém `permission:` e Policy próprios.
`RouteCoverageTest` impõe isso a todas as rotas `admin/*`.

## Visibilidade de menu ≠ autorização

`GET /menus/tree` devolve os menus **ativos** em que o ator tem
`{key}.view`, em qualquer profundidade. Um filho só aparece se o pai
aparecer. A árvore é uma **projeção** da camada 3: a interface pode esconder
itens a partir dela, mas quem protege a API continuam sendo as camadas 1 a 5.
Por isso a árvore é acessível a qualquer usuário autenticado: ela só revela
o que o próprio ator já pode ver. Um teste garante que aparecer na árvore
não concede acesso (`MenuTreeTest`).

## Dados do cliente nunca são autorização

- O ator vem sempre do token, nunca do corpo.
- `is_system` não é aceito em menus, e `Menu` não o tem em `#[Fillable]`. Em perfis, desde a revisão da Fase 4.4, só o Administrador o envia (`prohibited_if`); para os demais é 422.
- `key` de menu é `prohibited` na atualização.
- `is_active` não é aceito por `UserStoreRequest`/`UserUpdateRequest`.
- Controllers persistem apenas `$request->validated()`.
- As Policies que recebem o conjunto pedido (`assignProfiles`, `syncMenus`)
  avaliam a entrada ainda não validada de forma conservadora: na dúvida,
  negam.

## Deny by default

- camada 1: sem token, token expirado ou dono inativo → 401;
- camada 2: ability ausente → 403;
- camada 3: sem linha na matriz, flag `false` ou chave desconhecida → 404;
- camada 4: métodos retornam `false` se nenhuma condição concede;
- Gate: uma ação sem método na Policy é negada.

## Códigos de resposta

A convenção do ADR-0006 foi mantida: negação funcional é **404**, para não
revelar a área. Regras contextuais em escrita respondem **403**, porque o
ator já sabe que a área existe. Ability ausente é **403**, e o dono do token
conhece as rotas. Violação de invariante é **409**. Uma padronização completa
fica para o [FIND-020](../findings/README.md#find-020--respostas-de-autorização-e-de-tokens-inconsistentes).
