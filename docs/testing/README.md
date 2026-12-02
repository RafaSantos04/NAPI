# Estratégia de testes

[← Documentação](../README.md) · [Testes de segurança](security-tests.md)

## Configuração

- **Pest 4** sobre PHPUnit 12 (`composer test`).
- **Banco real**: PostgreSQL `napi_test` (`phpunit.xml`), não SQLite, para
  exercitar `citext`, FKs e cascades de verdade
  ([ADR-0002](../architecture/decisions/ADR-0002-postgresql.md)).
- `RefreshDatabase` em todo `tests/Feature` (`tests/Pest.php`).
- `tests/Feature/IAM/*`, `tests/Feature/Security/*`, `tests/Feature/Admin/*` (desde a Fase 4.2) e `tests/Feature/SecurityLab/*` (Fases 5.1 e 5.2, com o laboratório ligado por `config()`) rodam o `DatabaseSeeder`
  antes de cada teste. O escopo é limitado a esses diretórios para não colidir
  com testes que criam o próprio perfil `admin` via factory (comentário em
  `tests/Pest.php`).
- `Model::shouldBeStrict()` fica ativo nos testes: lazy loading e mass
  assignment indevidos quebram a suíte.
- Qualidade complementar: `composer lint` (Pint) e `composer analyse`
  (Larastan nível 6 em `app/`).

## Inventário (628 testes, P2)

| Categoria | Arquivo | Testes | Nível |
|---|---|---|---|
| Authentication | `Feature/IAM/AuthenticationTest.php` | 6 | HTTP |
| Authorization | `Feature/IAM/AuthorizationTest.php` | 6 | HTTP + Policy direta |
| Profiles | `Feature/IAM/ProfileTest.php` | 6 | HTTP |
| Menus | `Feature/IAM/MenuTest.php` | 4 | HTTP |
| Users ↔ Profiles | `Feature/IAM/UserProfileSyncTest.php` | 4 | HTTP + evento |
| Tokens | `Feature/IAM/TokenManagementTest.php` | 3 | HTTP |
| Audit | `Feature/IAM/AuditEventTest.php` | 2 | HTTP + banco |
| Security: abilities | `Feature/Security/TokenAbilityTest.php` | 14 | HTTP, Bearer real |
| Security: usuário inativo | `Feature/Security/DisabledUserAuthenticationTest.php` | 6 | HTTP, Bearer real |
| Security: permissões funcionais | `Feature/Security/AuthorizationMatrixTest.php` | 23 | model + HTTP, Bearer real |
| Security: escalação | `Feature/Security/PrivilegeEscalationTest.php` | 15 | HTTP, Bearer real |
| Security: último admin | `Feature/Security/AdminInvariantTest.php` | 7 | HTTP + Action |
| Security: auditoria | `Feature/Security/AuditIntegrityTest.php` | 11 | HTTP + banco + evento |
| Security: árvore de menus | `Feature/Security/MenuTreeTest.php` | 7 | HTTP, Bearer real |
| Security: cobertura de rotas | `Feature/Security/RouteCoverageTest.php` | 14 | rotas registradas + HTTP |
| Security: árvore de projetos (P2-T05) | `Feature/Security/ProjectTreeSecurityTest.php` | 53 | HTTP, Bearer real + rotas registradas + banco |
| Tenancy: Organizations | `Feature/Tenancy/OrganizationTest.php` | 10 | HTTP + model + trigger |
| Tenancy: memberships | `Feature/Tenancy/OrganizationMembershipTest.php` | 14 | HTTP + constraints + trigger |
| Tenancy: isolamento | `Feature/Tenancy/TenantIsolationTest.php` | 5 | HTTP, Bearer real |
| Tenancy: último owner | `Feature/Tenancy/OrganizationOwnerInvariantTest.php` | 8 | HTTP + Actions |
| Tenancy: matriz de papéis (P2) | `Unit/Domain/Tenancy/Enums/OrganizationRoleTest.php` | 20 | unitário, sem framework |
| Projects (P2) | `Feature/Projects/ProjectTest.php`, `ProjectIntegrityTest.php` | 32 + 5 | HTTP + Policy + SQL direto |
| Applications (P2) | `Feature/Applications/ApplicationTest.php`, `ApplicationIntegrityTest.php` | 31 + 5 | HTTP + Policy direta + SQL direto |
| Environments (P2) | `Feature/Environments/EnvironmentTest.php`, `EnvironmentIntegrityTest.php` | 39 + 10 | HTTP + Action + Policy direta + SQL direto |
| Security Lab: acesso e feature flag | `Feature/SecurityLab/SecurityLabAccessTest.php` | 31 | HTTP, sessão `web` + Actions + seeder |
| Security Lab: teste IDOR | `Feature/SecurityLab/IdorTestExecutionTest.php` | 23 | HTTP + Action + Policy + constraints |
| Security Lab: teste Mass Assignment | `Feature/SecurityLab/MassAssignmentTestExecutionTest.php` | 36 | HTTP + Action + estado do banco + histórico |
| Security Lab: histórico do IDOR | `Feature/SecurityLab/SecurityLabHistoryTest.php` | 13 | HTTP |
| Admin: shell e sessão | `Feature/Admin/AdminShellTest.php` | 19 | HTTP, sessão `web` |
| Admin: usuários | `Feature/Admin/UserManagementTest.php` | 49 | HTTP (sessão e Bearer) + Action |
| Admin: perfis e matriz | `Feature/Admin/ProfileManagementTest.php` | 32 | HTTP (sessão e Bearer) + Action + exceção |
| Admin: menus | `Feature/Admin/MenuManagementTest.php` | 42 | HTTP (sessão e Bearer) + Action + constraint |
| Model/DB: Users | `Feature/UserTest.php` | 10 | Eloquent + constraints |
| Model/DB: Profiles | `Feature/ProfileTest.php` | 5 | Eloquent + constraints |
| Model/DB: Menus | `Feature/MenuTest.php` | 5 | Eloquent + constraints |
| Esqueleto | `Unit/ExampleTest.php`, `Feature/ExampleTest.php` | 2 | exemplos padrão do Laravel |

**Um teste unitário real** desde o P2: a matriz papel × permission
(`OrganizationRoleTest`), lógica pura de enum. As Actions e Policies são
testadas pela camada HTTP; as exceções chamam a Policy ou a Action
diretamente para provar uma barreira que o HTTP não alcança
(`prevents deleting a profile that still has users`, `denies ... without
relying on the route binding`, `rechecks the responsible membership inside
the action`).

## Padrões observados

- `tests/Feature/IAM/*` autentica com `actingAs()`, que **não** exercita o
  token Sanctum. Desde a Fase 3.2, `tests/Feature/Security/*` usa tokens reais
  (`asToken()`/`tokenFor()` em `tests/Pest.php`), cobrindo abilities e estado
  do token ([FIND-021](../findings/README.md#find-021--lacunas-de-testes-de-segurança)).
- `tests/Feature/Admin/*` autentica pela sessão. `adminLogin()` passa pelo
  formulário real (a sessão guarda o login); `actingAs()` só serve quando a
  persistência da sessão não importa. `adminUser()` cria um usuário com o
  perfil `admin`.
- Auditoria verificada por **cardinalidade** (`count() === 1`), não só por
  `exists()`.
- Ordem de eventos da auditoria: `orderBy('id')` ou `latest('id')`, nunca
  `created_at`. O `CURRENT_TIMESTAMP` é o início da transação, e o
  `RefreshDatabase` roda o teste numa só: todos os eventos empatam.
- Negação de acesso verificada por status (404 ou 403), não pelo corpo.
- Eventos: `Event::fake()` + `assertDispatched()` para o dispatch;
  requisição real + consulta em `audit_logs` para a reação.
- Constraints do banco verificadas esperando `QueryException`.

## Regra para mudanças futuras

Toda nova regra de autorização ou invariante de segurança deve entrar com um
teste que **falhe sem a regra**, e ser registrada em
[security-tests.md](security-tests.md).
