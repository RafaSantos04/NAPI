# Findings: Reality Check da Fase 3.1

[← Documentação](../README.md) · [Threat model](../security/threat-model.md)

Observações encontradas ao investigar o código após a Fase 3. A Fase 3.1 só
documentou. A **Fase 3.2** corrigiu os prioritários e adicionou a cada finding
um bloco **"Status (Fase 3.2)"**, preservando a descrição original, que
registra o comportamento como era ([Fase 3.2](../phases/phase-03-2-iam-hardening.md)).
A **Fase 4.2** acrescentou blocos "Status (Fase 4.2)" onde houve mudança
([Fase 4.2](../phases/phase-04-2-user-management.md)). As Fases 5.1 e 5.2
abriram os FIND-023 a FIND-025, cada um com o seu bloco de status.

Status usados: `OPEN` · `RESOLVED` · `DEFERRED` · `ACCEPTED RISK`. "RESOLVED
(parcial)" indica que o bloco descreve o que foi resolvido e o que continua
aberto ou adiado.

**Evidência "confirmado em execução":** na Fase 3.1, o comportamento foi
reproduzido com testes Pest temporários contra o banco `napi_test`, removidos
logo depois. Na Fase 3.2 essas reproduções viraram testes permanentes em
`tests/Feature/Security/`.
Nos demais casos, a evidência é a leitura do código citado.

**Severidade** só é atribuída quando há impacto técnico concreto:

| Severidade | Critério usado |
|---|---|
| High | Um controle de segurança declarado não funciona e o impacto é explorável |
| Medium | Falha de segurança ou integridade com pré-condição relevante, ou latente com alta chance de ser acionada na próxima fase |
| Low | Impacto limitado, defesa em profundidade ou correção de comportamento |
| Improvement | Consistência, manutenção ou clareza, sem risco direto |

## Resumo

| ID | Título | Categoria | Severidade | Status (Fase 3.2) | Status (Fase 4.2) |
|---|---|---|---|---|---|
| [FIND-001](#find-001--abilities-de-token-não-são-aplicadas) | Abilities de token não são aplicadas | Security | **High** | RESOLVED | = |
| [FIND-002](#find-002--listeners-de-auditoria-registrados-em-duplicidade) | Listeners de auditoria registrados em duplicidade | Architecture | Medium | RESOLVED | = |
| [FIND-003](#find-003--usuário-desativado-continua-autenticado) | Usuário desativado continua autenticado | Security | Medium | RESOLVED | = |
| [FIND-004](#find-004--duas-fontes-de-autorização-que-não-se-conhecem) | Duas fontes de autorização que não se conhecem | Architecture | Medium | RESOLVED | = |
| [FIND-005](#find-005--menus-são-chaves-de-autorização-sem-proteção-de-sistema) | Menus são chaves de autorização sem proteção de sistema | Security | Medium | RESOLVED | = |
| [FIND-006](#find-006--regra-do-último-administrador-tem-janela-de-corrida-e-resposta-500) | Regra do último administrador tem janela de corrida e resposta 500 | Security | Medium | RESOLVED | = |
| [FIND-007](#find-007--userhaspermission-é-um-stub-que-sempre-autoriza) | `User::hasPermission()` é um stub que sempre autoriza | Security | Medium | RESOLVED | = |
| [FIND-008](#find-008--hash-de-cpf-é-reversível-por-força-bruta) | Hash de CPF é reversível por força bruta | Security | Medium | OPEN | OPEN (deferred) |
| [FIND-009](#find-009--perfil-dev-lista-todos-os-usuários-mas-não-pode-ver-nenhum) | Perfil `dev` lista todos os usuários mas não pode ver nenhum | Security | Medium | RESOLVED | = |
| [FIND-010](#find-010--árvore-de-menus-não-filtra-filhos-nem-inativos) | Árvore de menus não filtra filhos nem inativos | Architecture | Low | RESOLVED | = |
| [FIND-011](#find-011--validação-incompleta-na-sincronização-de-permissões) | Validação incompleta na sincronização de permissões | Maintainability | Low | RESOLVED | = |
| [FIND-012](#find-012--lacunas-de-cobertura-da-auditoria) | Lacunas de cobertura da auditoria | Security | Medium | RESOLVED (parcial) | = · CRUD de perfil e menu auditado nas Fases 4.3/4.4 |
| [FIND-013](#find-013--contexto-de-auditoria-acoplado-ao-processo-http-e-sem-atomicidade) | Contexto de auditoria acoplado ao processo HTTP e sem atomicidade | Architecture | Low | RESOLVED (parcial) | = |
| [FIND-014](#find-014--audit_logs-é-mutável) | `audit_logs` é mutável | Security | Low | OPEN | RESOLVED em P1 |
| [FIND-015](#find-015--expiração-de-token-aceita-valores-que-nunca-terão-efeito) | Expiração de token aceita valores que nunca terão efeito | Security | Low | RESOLVED (parcial) | = |
| [FIND-016](#find-016--rate-limiting-restrito-ao-login-e-por-emailip) | Rate limiting restrito ao login e por email+IP | Security | Low | OPEN | = · RESOLVED no P2.5-T02 |
| [FIND-017](#find-017--assigned_by-não-é-preenchido-pela-api) | `assigned_by` não é preenchido pela API | Maintainability | Low | RESOLVED | = |
| [FIND-018](#find-018--sinais-de-enumeração-no-login) | Sinais de enumeração no login | Security | Low | OPEN | = · RESOLVED no P2.5-T02 |
| [FIND-019](#find-019--menu-pode-ser-pai-de-si-mesmo) | Menu pode ser pai de si mesmo | Maintainability | Low | OPEN | = · RESOLVED na Fase 4.4 |
| [FIND-020](#find-020--respostas-de-autorização-e-de-tokens-inconsistentes) | Respostas de autorização e de tokens inconsistentes | Maintainability | Improvement | RESOLVED (parcial) | = · envelope de `store` unificado no P2 |
| [FIND-021](#find-021--lacunas-de-testes-de-segurança) | Lacunas de testes de segurança | Testing | Improvement | RESOLVED (parcial) | RESOLVED |
| [FIND-022](#find-022--documentação-e-histórico-divergem-do-código) | Documentação e histórico divergem do código | Documentation | Improvement | RESOLVED (parcial) | RESOLVED |
| [FIND-023](#find-023--análise-estática-ignorava-os-casts-dos-models) | Análise estática ignorava os casts dos models | Maintainability | Improvement | — | — (aberto e resolvido na Fase 5.1) |
| [FIND-024](#find-024--personas-do-security-lab-são-contas-administráveis) | Personas do Security Lab são contas administráveis | Security | Low | — | — (aberto na Fase 5.2, OPEN deferred) |
| [FIND-025](#find-025--resultado-da-última-execução-não-era-filtrado-por-teste) | Resultado da última execução não era filtrado por teste | Maintainability | Low | — | — (aberto e resolvido na Fase 5.2) |
| [FIND-026](#find-026--bytes-inválidos-em-utf-8-num-formulário-viram-erro-500) | Bytes inválidos em UTF-8 num formulário viram erro 500 | Maintainability | Low | — | — (aberto na Fase 4.4, RESOLVED no P2.5-T04) |
| [FIND-027](#find-027--limiter-do-login-da-api-diferencia-maiúsculas-no-e-mail) | Limiter do login da API diferencia maiúsculas no e-mail | Security | Medium | — | — (aberto na análise do P2.5, RESOLVED no P2.5-T02) |
| [FIND-028](#find-028--rate-limiting-não-é-atômico-entre-requisições-simultâneas) | Rate limiting não é atômico entre requisições simultâneas | Security | Low | — | — (aberto na análise do P2.5, RESOLVED no P2.5-T02) |
| [FIND-029](#find-029--429-do-login-sai-sem-retry-after) | 429 do login sai sem `Retry-After` | Maintainability | Low | — | — (aberto na análise do P2.5, RESOLVED no P2.5-T02) |
| [FIND-030](#find-030--limites-por-ip-dependem-de-proxies-confiáveis-não-configurados) | Limites por IP dependem de proxies confiáveis não configurados | Security | Low | — | — (aberto na análise do P2.5, RESOLVED no P2.5-T02) |
| [FIND-031](#find-031--listas-e-senhas-sem-limite-de-tamanho-na-validação) | Listas e senhas sem limite de tamanho na validação | Security | Low | — | — (aberto na análise do P2.5, RESOLVED no P2.5-T03) |
| [FIND-032](#find-032--tokens-por-usuário-sem-teto-e-listagem-sem-paginação) | Tokens por usuário sem teto e listagem sem paginação | Security | Low | — | — (aberto na análise do P2.5, RESOLVED parcial no P2.5-T03; teto DEFERRED) |
| [FIND-033](#find-033--login-do-admin-e-login-da-api-com-orçamentos-independentes) | Login do admin e login da API com orçamentos independentes | Security | Medium | — | — (aberto na revisão Admin × API do P2.5, RESOLVED no P2.5-T02) |
| [FIND-034](#find-034--sem-contador-por-identidade-independente-do-ip) | Sem contador por identidade independente do IP | Security | Medium | — | — (aberto na revisão Admin × API do P2.5, RESOLVED no P2.5-T02) |
| [FIND-035](#find-035--conta-privilegiada-troca-a-senha-por-token-na-api) | Conta privilegiada troca a senha por token na API | Security | Medium | — | — (aberto na revisão Admin × API do P2.5, RESOLVED no P2.5-T06) |
| [FIND-036](#find-036--token-derivado-pode-viver-mais-que-o-token-de-origem) | Token derivado pode viver mais que o token de origem | Security | Low | — | — (aberto na revisão Admin × API do P2.5, RESOLVED no P2.5-T06) |
| [FIND-037](#find-037--rotas-de-storage-fora-dos-limites-de-entrada) | Rotas de storage fora dos limites de entrada | Security | Low | — | — (aberto e resolvido no JUDGE do P2.5) |
| [FIND-038](#find-038--seeder-cria-administrador-com-senha-conhecida) | Seeder cria administrador com senha conhecida | Security | Medium | — | — (aberto no JUDGE do P2.5, RESOLVED em 2026-11-01) |
| [FIND-039](#find-039--campos-longos-do-documento-derrubam-o-import-com-500) | Campos longos do documento derrubam o import com 500 | Security | Low | — | — (aberto e resolvido no JUDGE do P3) |
| [FIND-040](#find-040--tags-php-do-yaml-viram-null-em-silêncio) | Tags PHP do YAML viram `null` em silêncio | Security | Low | — | — (aberto e resolvido no JUDGE do P3) |
| [FIND-041](#find-041--chave-gigante-no-contrato-estoura-o-orçamento-do-import) | Chave gigante no contrato estoura o orçamento do import | Security | Low | — | — (aberto no P3-T07, resolvido no P3-T08) |
| [FIND-042](#find-042--path-longo-derruba-o-import-com-500) | Path longo derruba o import com 500 | Security | Low | — | — (aberto no P3-T08, resolvido no P3-T09) |
| [FIND-043](#find-043--caractere-nul-trunca-textos-e-derruba-a-auditoria-da-recusa) | Caractere NUL trunca textos e derruba a auditoria da recusa | Security | Low | — | — (aberto no P3-T08, resolvido no P3-T09) |

Contagem: 1 High · 14 Medium · 24 Low · 4 Improvement. Nenhum Critical.

Em 2026-11-01: FIND-038 **RESOLVED** (seeder de demonstração só em `local` e
`testing`). Ficam **2 OPEN** (FIND-008 e 024).

Em 2026-12-02: FIND-041 aberto no P3-T07 e **RESOLVED** no P3-T08, que abriu
FIND-042 e 043; os dois foram **RESOLVED** no P3-T09. Ficam **2 OPEN**
(FIND-008 e 024).

Após o JUDGE do P2.5 (2026-10-30): FIND-037 aberto e **RESOLVED**; FIND-038
**OPEN**, fora do escopo do gate. Ficam **3 OPEN** (FIND-008, 024 e 038).

Após o P2.5-T04 (2026-10-30): FIND-026 **RESOLVED**. Ficam **2 OPEN**, ambos
adiados para hardening (FIND-008 e 024), fora do escopo do P2.5.

Após o P2.5-T03 (2026-10-30): FIND-031 **RESOLVED** e FIND-032 **RESOLVED
(parcial)**, com o teto de tokens por usuário `DEFERRED`. Ficam **3 OPEN**
(FIND-008, 024 e 026).

Após o P2.5-T06 (2026-10-30): FIND-035 e 036 **RESOLVED**. Ficam **5 OPEN**
(FIND-008, 024, 026, 031 e 032).

Após o P2.5-T02 (2026-10-30): **8 RESOLVED** na task (FIND-016, 018, 027,
028, 029, 030, 033 e 034; o 028 com a exceção das rotas autenticadas
registrada no ADR-0013) e **7 OPEN** (FIND-008, 024, 026, 031, 032, 035 e
036), todos com task no quadro, exceto os adiados 008 e 024.

Na análise do P2.5 (2026-10-30): **seis findings novos** (FIND-027 a
FIND-032), todos no escopo das tasks da fase. A análise também ampliou a
evidência do FIND-016 (o login do admin tem a mesma chave) e do FIND-026
(query string da API).

Na revisão Admin × API do mesmo dia (comentários dos cards T01, T02 e T05):
**mais quatro findings** (FIND-033 a FIND-036) e uma task nova, a P2.5-T06.
Ficam **15 OPEN** (FIND-008, 016, 018, 024, 026 e 027 a 036). Distribuição
pelas tasks do quadro:

| Task | Findings |
|---|---|
| P2.5-T01 (ADR-0013) | decisões de todos os abaixo |
| P2.5-T02 (proteção de credenciais e rate limiting) | FIND-016, 018, 027, 028, 029, 030, 033, 034 |
| P2.5-T03 (corpo e `max:`) | FIND-031, 032 (paginação; o teto de tokens fica adiado) |
| P2.5-T04 (UTF-8) | FIND-026 |
| P2.5-T06 (fronteira da conta privilegiada) | FIND-035, 036 |

Após P1: **21 RESOLVED**, 4 deles parcialmente, e **5 OPEN** (FIND-008,
016, 018, 024 e 026). O FIND-014 foi resolvido com proteção no model e
trigger append-only no PostgreSQL.

Após as Fases 4.3 e 4.4: **20 RESOLVED** (o FIND-019 passou a resolvido; o FIND-012 continua parcial, agora só com o login falho em aberto), 4 deles parcialmente, e **6 OPEN** (FIND-008, 014, 016, 018, 024 e o novo FIND-026).

Após a Fase 5.2: **19 RESOLVED** (o FIND-025 foi aberto e resolvido na própria fase), 4 deles parcialmente, e **6 OPEN** (FIND-008, 014, 016, 018, 019 e o novo FIND-024, que registra uma dívida já descrita no ADR-0010). O teste de Mass Assignment não abriu finding de segurança; os riscos que ele introduz estão no [threat model](../security/threat-model.md#security-lab).

Após a Fase 5.1: **18 RESOLVED** (o FIND-023 foi aberto e resolvido na própria fase), 4 deles parcialmente, e **5 OPEN** (FIND-008, 014, 016, 018, 019). O Security Lab não abriu finding de segurança; os riscos que ele introduz estão no [threat model](../security/threat-model.md#security-lab).

Após a Fase 4.2: **17 RESOLVED**, agora só 4 deles parcialmente (FIND-021 e FIND-022 passaram de parcial a completo), e **5 OPEN**. O FIND-008 continua aberto e adiado, sem aumento de superfície. Nenhum finding novo foi aberto. Na tabela, `=` indica sem mudança na fase.

Após a Fase 3.2: **17 RESOLVED**, 6 deles parcialmente (o bloco de status diz o que ficou aberto ou adiado), e **5 OPEN** (FIND-008, 014, 016, 018, 019). O único High (FIND-001) e 8 dos 9 Medium foram resolvidos; o Medium restante é o FIND-008.

---

## FIND-001 — Abilities de token não são aplicadas

**Categoria:** Security · **Severidade:** High

### Evidence

- `TokenController::store` aceita `abilities` (`read`, `write`, `delete`) e as grava; o login emite `['read', 'write']`.
- Nenhuma ocorrência de `tokenCan`, `abilities:` ou `ability:` em `app/`, `routes/` ou `bootstrap/`.
- **Confirmado em execução**: um token de admin criado só com `['read']` executou `DELETE /api/v1/users/{id}` com resposta 200.

### Current behavior

O escopo declarado do token é ignorado. Qualquer token tem todo o poder do
seu dono.

### Risk

O controle existe na interface (validação, listagem, mensagem de criação),
então o usuário acredita que limitou o token. Um token "somente leitura"
vazado de um admin permite excluir usuários, alterar perfis e mudar a matriz.

### Recommendation

Aplicar as abilities nas rotas (middlewares `abilities`/`ability` do
Sanctum, com aliases em `bootstrap/app.php`), por exemplo `read` em GET e
`write`/`delete` nas mutações. Alternativa: remover o recurso de abilities
até que seja aplicado. Criar testes com `withToken()`; `actingAs()` não
exercita abilities.

### Suggested phase

Hardening, antes da Fase 4.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** Sanctum grava as abilities, mas só as verifica quando a rota pede (`abilities:`/`ability:`) ou o código chama `tokenCan()`. Nenhum dos dois existia.

**Resolution:** `EnsureTokenAbility` (alias `token.ability`) aplicado a todo o grupo autenticado, derivando a ability do método HTTP: GET/HEAD/OPTIONS→`read`, POST/PUT/PATCH→`write`, DELETE→`delete`. O login passou a emitir as três abilities. `TokenStoreRequest::authorize` impede um token de emitir outro com abilities maiores que as dele.

**Tests:** `tests/Feature/Security/TokenAbilityTest.php`

**Commit:** `85ed964` · testes em `e6e11c8`

---

## FIND-002 — Listeners de auditoria registrados em duplicidade

**Categoria:** Architecture · **Severidade:** Medium

### Evidence

- `AppServiceProvider::boot()` chama `Event::listen()` para os três listeners.
- O Laravel 13 também os descobre automaticamente em `app/Listeners`.
- `php artisan event:list` mostra cada listener duas vezes (`AuditUserLogin` e `AuditUserLogin@handle`).
- **Confirmado em execução**: um login gera 2 linhas `login`; uma atribuição de perfis gera 2 linhas `profile_assigned`.

### Current behavior

Todo evento auditado é gravado em dobro.

### Risk

A trilha de auditoria perde fidelidade: contagens, detecção de anomalias e
relatórios ficam errados. Qualquer listener futuro com efeito externo
(e-mail, webhook) também rodaria duas vezes.

### Recommendation

Manter um único mecanismo de registro: remover os `Event::listen()` e confiar
na discovery, ou desativar a discovery e manter o registro explícito.
Adicionar teste que verifique `count() === 1`.

### Suggested phase

Hardening. Correção de uma linha; o erro foi introduzido na Fase 3.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** O Laravel 13 descobre automaticamente listeners em `app/Listeners` (`Class@handle`), e o `AppServiceProvider` os registrava de novo com `Event::listen()` (`Class`). Confirmado em `php artisan event:list`.

**Resolution:** Os `Event::listen()` foram removidos, e a discovery ficou como único mecanismo. Os três listeners foram substituídos por `RecordAuditLog`, que escuta o contrato `Auditable`; `event:list` mostra um único registro.

**Tests:** `tests/Feature/Security/AuditIntegrityTest.php` (`count() === 1` por ação)

**Commit:** `6ba00f0` · testes em `e6e11c8`

---

## FIND-003 — Usuário desativado continua autenticado

**Categoria:** Security · **Severidade:** Medium

### Evidence

- `AuthController::login` rejeita `is_active = false`.
- `auth:sanctum` não verifica `is_active`; nenhum middleware o faz.
- `UserUpdateRequest` não aceita `is_active`, então não há como desativar pela API.
- **Confirmado em execução**: após `is_active = false`, um token emitido antes continuou retornando 200 em `/auth/me`.

### Current behavior

Desativar uma conta impede novos logins, mas não encerra o acesso existente
por até 7 dias.

### Risk

Em um incidente (conta comprometida, desligamento), a desativação não tem
efeito imediato.

### Recommendation

Revogar os tokens ao desativar e/ou recusar requisições de usuários inativos
(middleware ou callback de autenticação do Sanctum). Expor a desativação em
um endpoint próprio, auditado.

### Suggested phase

Hardening / Fase 4 (a área administrativa vai precisar desativar usuários).

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** A guarda do Sanctum valida o token (hash, expiração, `tokenable` existente), mas não conhece o conceito de conta ativa.

**Resolution:** Enforcement num único ponto: `Sanctum::authenticateAccessTokensUsing` no `AppServiceProvider` recusa o token cujo dono não está ativo (401). Higiene: hook `updated` em `User` apaga os tokens quando `is_active` passa a `false`. O endpoint de desativação ficou para a Fase 4.

**Tests:** `tests/Feature/Security/DisabledUserAuthenticationTest.php`

**Commit:** `85ed964` (enforcement), `2392411` (higiene) · testes em `e6e11c8`

### Status (Fase 4.2)

**Status:** RESOLVED (sem mudança). O endpoint adiado foi entregue: `DeactivateUser` (API `POST /users/{id}/deactivate` e área administrativa) revoga os tokens, remove as sessões web e respeita a invariante de administrador; `ActivateUser` não restaura credenciais. **Tests:** `tests/Feature/Admin/UserManagementTest.php` (`Deactivate user`, `Activate user`).

---

## FIND-004 — Duas fontes de autorização que não se conhecem

**Categoria:** Architecture · **Severidade:** Medium

### Evidence

- Matriz orientada a dados: `menu_profiles` + `CheckPermission`.
- Policies orientadas a código: `hasProfile('admin')`/`hasProfile('dev')` em `app/Policies/*`.
- **Confirmado em execução**: um usuário com perfil customizado `editor`, com CRUD completo em `profiles.index` na matriz, recebeu 404 em `GET /profiles` (negado pela Policy).

### Current behavior

O acesso efetivo é a interseção. Perfis novos criados pela API não concedem
praticamente nada, porque as Policies só conhecem os slugs `admin` e `dev`.

### Risk

Funcional e de segurança. O modelo de permissões configurável é, na prática,
fixo em código. Administradores podem acreditar que concederam ou revogaram
algo pela matriz sem efeito real. Duas fontes divergentes são terreno para
brechas quando uma mudar sem a outra.

### Recommendation

Decidir em ADR qual camada é a autoridade para "pode fazer a ação X na área
Y". Uma opção é as Policies consultarem a matriz para a parte baseada em
papel e ficarem só com as regras de instância (sistema, filhos,
auto-exclusão).

### Suggested phase

Antes da Fase 4. A área administrativa depende de perfis configuráveis
funcionarem.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** As Policies nasceram antes da matriz ter uma API de consulta reutilizável e decidiam por slug. A matriz só existia dentro do `CheckPermission`.

**Resolution:** `User::hasPermission("{key}.{ação}")` é a única resposta funcional, usada pelo middleware, pelas Policies e pela árvore. As Policies ficaram só com regras contextuais e anti-escalação. Decisão registrada no [ADR-0008](../architecture/decisions/ADR-0008-layered-authorization-model.md).

**Tests:** `tests/Feature/Security/AuthorizationMatrixTest.php`, `PrivilegeEscalationTest.php`

**Commit:** `2392411`, `85ed964` · testes em `e6e11c8`

---

## FIND-005 — Menus são chaves de autorização sem proteção de sistema

**Categoria:** Security · **Severidade:** Medium

### Evidence

- `route_name` do menu é a chave usada por `permission:{route_name},...`.
- `MenuPolicy::update/delete` exigem só `admin`; não há `is_system` em menus.
- `ProfilePolicy::syncMenus` bloqueia perfis `is_system`, inclusive `admin`.
- **Confirmado em execução**: o admin renomeou o `route_name` de `menus.index` (200) e em seguida recebeu 404 em `GET /menus`.
- **Confirmado em execução**: `syncMenus` no perfil `admin` responde 403.

### Current behavior

- Um admin pode, pela API, renomear ou excluir (se não tiver filhos) os menus
  que autorizam `users`, `menus` e `permissions`, e perder o acesso a essas
  áreas sem recuperação pela API. Excluir o menu também apaga as permissões em
  cascata.
- Menus criados depois do seed nunca podem ser concedidos ao perfil `admin`
  pela API.

### Risk

Lockout administrativo, a mesma classe de problema que a regra do último
admin tenta evitar, por outro caminho. Também há negação de serviço
autoinfligida.

### Recommendation

Marcar menus-chave como de sistema (imutáveis em `route_name` e não
excluíveis) e/ou desacoplar a chave de autorização do registro de navegação.
Definir como o perfil admin recebe permissões em menus novos, por exemplo com
um bypass explícito de admin na matriz, registrado em ADR.

### Suggested phase

Hardening, antes da Fase 4.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** O `route_name` fazia dois papéis, navegação (editável) e identificador de permissão, e o perfil `admin` recebia acesso por linhas da matriz que ele mesmo não podia editar.

**Resolution:** Coluna nova `menus.key`, única e imutável (`prohibited` na atualização), usada como identificador de permissão; `route_name` passou a ser só navegação. Os menus-chave são `is_system` e não podem ser excluídos. O `admin` detém todas as permissões funcionais implicitamente, inclusive de menus novos. As colunas entraram na migration de criação de `menus`, já que ainda não há banco de produção.

**Tests:** `tests/Feature/Security/AuthorizationMatrixTest.php` (`Stable permission keys`)

**Commit:** `2392411`, `85ed964`; seed em `dc5066a` · testes em `e6e11c8`

---

## FIND-006 — Regra do último administrador tem janela de corrida e resposta 500

**Categoria:** Security · **Severidade:** Medium

### Evidence

`app/Domain/IAM/Actions/AssignProfilesToUser.php`:

- faz a contagem de outros admins e depois `sync()`, sem `DB::transaction` nem `lockForUpdate`;
- conta usuários com perfil `admin` sem filtrar `is_active`. **Confirmado em execução**: com um segundo admin inativo, o único admin ativo removeu o próprio perfil admin (200);
- lança `\Exception` genérica, e o teste espera 500.

### Current behavior

Protege o caso sequencial simples. Não protege requisições concorrentes nem
o caso de restarem apenas admins inativos.

### Risk

Lockout administrativo em condições específicas. O 500 é tratado como erro de
servidor: vai para os logs como falha, não informa o cliente e, com
`APP_DEBUG=true`, expõe stack trace.

### Recommendation

Executar a checagem e o `sync()` numa transação com lock das linhas
relevantes; contar apenas admins ativos; usar uma exceção de domínio
(ex.: `LastAdministratorException`) renderizada como 409 ou 422, e ajustar o
teste.

### Suggested phase

Hardening.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** Check-then-act sem transação nem lock; a contagem ignorava `is_active`; a regra lançava `\Exception`.

**Resolution:** Invariante "≥ 1 administrador ativo" em `EnsureActiveAdministratorRemains`, chamada dentro de `DB::transaction` com `SELECT … FOR UPDATE` na linha do perfil `admin`, por `AssignProfilesToUser` e pela nova Action `DeleteUser`. Violação: `LastActiveAdministratorException` → 409, fora do report. A serialização foi verificada manualmente no PostgreSQL (segunda conexão bloqueada com `55P03`).

**Tests:** `tests/Feature/Security/AdminInvariantTest.php`, `IAM/UserProfileSyncTest.php` (500 → 409)

**Commit:** `6ba00f0` · testes em `e6e11c8`

---

## FIND-007 — `User::hasPermission()` é um stub que sempre autoriza

**Categoria:** Security · **Severidade:** Medium

### Evidence

`app/Models/User.php`: `hasPermission(string $routeName, string $action): bool { return true; }`,
com o comentário "Implementado na Fase 2, aqui é só stub". Não há chamadas
hoje.

### Current behavior

Método público de autorização que falha aberto (fail-open).

### Risk

Latente. A próxima fase (área administrativa Blade) tende a precisar de
exatamente essa pergunta ("posso ver este menu?"). Como o nome do método
sugere um controle de acesso, quem o usar vai conceder tudo a todos.

### Recommendation

Implementar reutilizando a mesma consulta do `CheckPermission` (uma única
fonte) ou remover o método.

### Suggested phase

Antes da Fase 4.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** O stub da Fase 1 nunca foi atualizado quando a lógica real foi escrita no `CheckPermission` (Fase 2).

**Resolution:** `hasPermission(string $permission)` foi implementada de verdade e é agora a fonte única: fail-closed para formato, ação ou chave desconhecidos; admin implícito; resultado carregado uma vez por instância.

**Tests:** `tests/Feature/Security/AuthorizationMatrixTest.php` (`Functional permissions`)

**Commit:** `2392411` · testes em `e6e11c8`

---

## FIND-008 — Hash de CPF é reversível por força bruta

**Categoria:** Security · **Severidade:** Medium

### Evidence

`UserDetails::hashCpf()` = `hash('sha256', dígitos)`, sem salt ou pepper.
`cpf_hash` é `unique`.

### Current behavior

O CPF não é guardado em claro, mas o hash é determinístico sobre um espaço de
cerca de 10⁹ valores válidos.

### Risk

Com acesso ao banco, recuperar todos os CPFs por enumeração leva de minutos a
horas. A pseudonimização prometida pela coluna não resiste. Há impacto LGPD.
Não há exposição pela API hoje: `user_details` não aparece em nenhum Resource.

### Recommendation

Usar HMAC com chave secreta fora do banco (preserva a busca por igualdade e a
unicidade) e/ou criptografia reversível (`encrypted` cast) se o valor
precisar ser lido. Registrar em ADR.

### Suggested phase

Antes de qualquer fase que colete CPF.

### Status (Fase 3.2)

**Status:** OPEN

**Nota:** Fora do escopo da Fase 3.2. Deve ser tratado antes de qualquer fase que colete CPF.

### Status (Fase 4.2)

**Status:** OPEN (DEFERRED). A administração de usuários **não** lê, exibe, busca nem edita CPF, então a Fase 4.2 não aumentou a superfície do finding. A correção recomendada (HMAC-SHA-256 sobre o CPF normalizado, com uma chave própria vinda de configuração, fora do banco e distinta de `APP_KEY` para não acoplar a rotação) exige migração dos hashes existentes e uma decisão sobre rotação da chave. Fica como pré-requisito de qualquer tela que use CPF. **Tests:** `UserManagementTest › lists users with status and profiles, without sensitive data` (o hash não aparece).

---

## FIND-009 — Perfil `dev` lista todos os usuários mas não pode ver nenhum

**Categoria:** Security · **Severidade:** Medium

### Evidence

- `UserPolicy::viewAny` permite `admin` e `dev`; `UserPolicy::view` permite só a si mesmo ou `admin`.
- O `MenuSeeder` dá a `dev` `can_view` em `users.index`, com o comentário "needed for self-service endpoints".
- **Confirmado em execução**: `dev` recebeu 200 em `GET /users` com os 3 usuários (nome, e-mail, estado). O teste `prevents user from viewing other users` mostra que `GET /users/{outro}` retorna 404 para o mesmo `dev`.

### Current behavior

A listagem expõe exatamente os dados que a rota de detalhe esconde.

### Risk

Exposição de dados pessoais (e-mails) a um papel cuja intenção registrada é
autoatendimento. Contradiz a INV-10.

### Recommendation

Alinhar `viewAny` e `view`: restringir `index` a admin ou filtrar a listagem
pelo que o ator pode ver. Adicionar teste de listagem para `dev`.

### Suggested phase

Hardening.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** `viewAny` e `view` tinham regras diferentes, e o seed dava `users.view` ao `dev` com a intenção de autoatendimento.

**Resolution:** `viewAny` e `view` exigem a mesma permissão, `users.view`. Por decisão do responsável pelo projeto, o `dev` ficou só com autoatendimento (`/auth/me`), e a linha foi removida do seed. `dev` recebe 404 em `/users` e em `/users/{id}`.

**Tests:** `tests/Feature/Security/AuthorizationMatrixTest.php` (`limits dev to self-service`, `keeps list and detail consistent…`)

**Commit:** `85ed964`; seed em `dc5066a` · testes em `e6e11c8`

---

## FIND-010 — Árvore de menus não filtra filhos nem inativos

**Categoria:** Architecture · **Severidade:** Low

### Evidence

`MenuController::tree`: filtra raízes por `can_view` dos perfis do ator,
mas carrega `children` sem filtro de permissão nem de `is_active`, e as raízes
também não são filtradas por `is_active`. Carrega só um nível. A rota exige
`permission:menus.index,view`. **Confirmado em execução**: com
`permissions.index` inativo, ele ainda apareceu como filho de
`profiles.index`.

### Current behavior

- A árvore mostra itens que o usuário não pode acessar e itens desativados.
- Só quem tem permissão de ver **o gerenciamento de menus** (hoje apenas
  admin) recebe a própria navegação; `dev` recebe 404.

### Risk

Não concede acesso, porque as rotas filhas continuam protegidas. Expõe nomes
de áreas e torna o endpoint inútil como navegação para não-admins.

### Recommendation

Filtrar filhos por `can_view` e todos os níveis por `is_active`; tornar
`/menus/tree` acessível a qualquer autenticado, já que ela só devolve o que o
próprio ator vê. Definir a profundidade suportada.

### Suggested phase

Fase 4 (a área administrativa vai consumir a árvore).

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** A árvore filtrava só as raízes, pela matriz, e carregava um nível de filhos sem filtro.

**Resolution:** `MenuController::tree` carrega os menus ativos, filtra por `hasPermission("{key}.view")` e monta a árvore em memória a partir das raízes, em qualquer profundidade. Filhos só aparecem sob pai visível, e ciclos ficam inalcançáveis. A rota ficou acessível a qualquer autenticado com `read`.

**Tests:** `tests/Feature/Security/MenuTreeTest.php`

**Commit:** `6ba00f0`, `85ed964` (rota) · testes em `e6e11c8`

---

## FIND-011 — Validação incompleta na sincronização de permissões

**Categoria:** Maintainability · **Severidade:** Low

### Evidence

`SyncMenusRequest` valida os valores de `permissions.*`, mas não as
**chaves** (IDs de menu).

- **Confirmado em execução**: um ULID de menu inexistente resultou em 500 (violação de FK).
- **Confirmado em execução**: `permissions: []` resulta em 422, porque `required` rejeita array vazio. Não é possível remover todas as permissões de um perfil.
- Não há limite de tamanho do array.

### Risk

Erro de servidor para entrada de cliente, e uma operação legítima
(revogar tudo) impossível.

### Recommendation

Validar as chaves contra `menus.id`, trocar `required` por `present` e
limitar o tamanho.

### Suggested phase

Hardening.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** As regras validavam só os valores de `permissions.*`.

**Resolution:** `present` em vez de `required` (permite revogar tudo), `max:200` e uma regra que valida as chaves contra `menus.id` (422 em vez de 500).

**Tests:** `tests/Feature/Security/PrivilegeEscalationTest.php` (`rejects unknown menu ids…`, `allows revoking every permission…`)

**Commit:** `85ed964` · testes em `e6e11c8`

---

## FIND-012 — Lacunas de cobertura da auditoria

**Categoria:** Security · **Severidade:** Medium

### Evidence

Auditados: `login`, `logout`, `user_deleted`, `profile_assigned`,
`permission_changed`. Não auditados: criar e atualizar usuário; CRUD de
perfil; CRUD de menu (incluindo mudança de `route_name`, que altera
autorização, [FIND-005](#find-005--menus-são-chaves-de-autorização-sem-proteção-de-sistema));
criação e revogação de token; login falho. **Confirmado em execução**: criar
um usuário não gerou linha de auditoria.

### Risk

Para um IAM, mudanças em perfis e menus são mudanças de autorização e ficam
sem trilha. Ataques de força bruta não deixam registro na aplicação.

### Recommendation

Definir em ADR o conjunto mínimo de ações auditáveis. Padronizar
`subject_type` (hoje `'User'` em `user_deleted` e FQCN nos listeners) e migrar
logout e exclusão para eventos.

### Suggested phase

Hardening / Fase 5.

### Status (Fase 3.2)

**Status:** RESOLVED (parcial) · restante DEFERRED

**Root cause:** Auditoria implementada caso a caso, sem um conjunto mínimo definido.

**Resolution:** Classificação registrada em [audit.md](../security/audit.md#cobertura). **Audit now**, implementado: `user_created`, `user_updated` (só nomes de campos), `user_deleted` (via evento), `token_created`, `token_revoked`, e `logout` migrado para evento. `subject_type` padronizado em FQCN. **Deferred** (Fase 5): login falho (junto com FIND-016/018) e CRUD de perfis e menus.

**Tests:** `tests/Feature/Security/AuditIntegrityTest.php`

**Commit:** `6ba00f0` · testes em `e6e11c8`

### Status (Fases 4.3 e 4.4)

**Status:** RESOLVED (parcial) · restante DEFERRED

**Resolution:** CRUD de perfil e de menu passou a ser auditado (`profile_created`, `profile_updated`, `profile_deleted`, `menu_created`, `menu_updated`, `menu_deleted`), pelas Actions que a API e o admin compartilham. Atualizações registram só os nomes dos campos; exclusões guardam a identidade (`slug`/`name`, `key`), porque a linha deixa de existir. Continua adiado o login falho.

**Tests:** `AuditIntegrityTest › records profile creation, update and deletion exactly once each`, `records menu creation, update and deletion exactly once each`, `records nothing for a rejected profile or menu change`; `ProfileManagementTest` e `MenuManagementTest`.

**Commit:** pending (Fases 4.3 e 4.4)

---

## FIND-013 — Contexto de auditoria acoplado ao processo HTTP e sem atomicidade

**Categoria:** Architecture · **Severidade:** Low

### Evidence

- Listeners usam `auth()->id()`; Actions usam `request()->ip()`.
- Nenhuma Action usa transação; o evento é disparado após o `sync()`.
- Não há configuração de `trustProxies` em `bootstrap/app.php`.

### Current behavior

Funciona porque tudo é síncrono e roda dentro da requisição.

### Risk

Enfileirar um listener gravaria ator nulo. Uma falha no listener deixa o
estado alterado sem trilha. Atrás de um proxy, o IP gravado seria o do proxy.

### Recommendation

Carregar ator e IP no evento, recebidos pela Action como contexto explícito,
e envolver estado e auditoria numa transação (ou usar o dispatch de eventos
após o commit). Configurar proxies confiáveis no deploy.

### Suggested phase

Hardening.

### Status (Fase 3.2)

**Status:** RESOLVED (parcial) · `trustProxies` DEFERRED

**Root cause:** Ator e IP eram lidos do processo HTTP (`auth()`, `request()`) em vez de viajar com o fato; o evento era disparado sem transação.

**Resolution:** Eventos auditáveis carregam `AuditContext` (ator, IP, UA) montado na borda; Actions e listeners não usam mais `auth()`/`request()`. As Actions e os controllers disparam o evento dentro de `DB::transaction`, e como o listener é síncrono, estado e trilha são atômicos. `trustProxies` é configuração de deploy e continua pendente.

**Tests:** `tests/Feature/Security/AuditIntegrityTest.php` (`takes the actor from the event…`), `AdminInvariantTest.php` (`leaves no audit trail for a rejected change`)

**Commit:** `6ba00f0` · testes em `e6e11c8`

---

## FIND-014 — audit_logs é mutável

**Categoria:** Security · **Severidade:** Low

### Evidence

`AuditLog` permite `update()`/`delete()`; a migration não cria trigger nem
restrição.

### Risk

Quem obtiver acesso de escrita ao banco, ou um bug futuro, pode alterar ou
apagar a trilha sem deixar vestígio. Hoje nenhum endpoint escreve nela.

### Recommendation

Bloquear `update`/`delete` no model e, no PostgreSQL, revogar UPDATE/DELETE
do papel da aplicação ou usar trigger. Considerar encadeamento por hash para
evidência de adulteração.

### Suggested phase

Fase 5.

### Status (Fase 3.2)

**Status:** OPEN

**Nota:** Fora do escopo da Fase 3.2 (Fase 5).

### Status (P1)

**Status:** RESOLVED

`AuditLog` recusa `update` e `delete`, e o trigger PostgreSQL
`audit_logs_append_only` bloqueia as mesmas operações quando Eloquent é
ignorado. Inserts do listener permanecem permitidos. **Tests:**
`OrganizationTest › Append-only audit trail` (model, query update e query
delete).

---

## FIND-015 — Expiração de token aceita valores que nunca terão efeito

**Categoria:** Security · **Severidade:** Low

### Evidence

`config/sanctum.php` define `expiration = 7 dias`, e o Sanctum invalida o
token quando qualquer um dos dois limites é atingido. `TokenController`
aceita `expires_in_days` até 365 e lista `expires_at`. **Confirmado em
execução**: um token com `expires_at` em 30 dias retornou 401 no 8º dia. Não
há `sanctum:prune-expired` agendado.

### Risk

O contrato da API mente sobre a validade real. O efeito é mais seguro, não
menos. Tokens expirados se acumulam no banco.

### Recommendation

Limitar `expires_in_days` ao teto global (ou tornar o teto configurável e
coerente) e agendar a limpeza.

### Suggested phase

Hardening.

### Status (Fase 3.2)

**Status:** RESOLVED (parcial) · limpeza DEFERRED

**Root cause:** A validação de `expires_in_days` ignorava o teto global do Sanctum.

**Resolution:** `TokenStoreRequest` limita `expires_in_days` ao teto derivado de `config("sanctum.expiration")` (7 dias), que também é o padrão. O agendamento de `sanctum:prune-expired` continua pendente.

**Tests:** `tests/Feature/Security/TokenAbilityTest.php` (`caps token lifetime…`)

**Commit:** `85ed964` · testes em `e6e11c8`

---

## FIND-016 — Rate limiting restrito ao login e por email+IP

**Categoria:** Security · **Severidade:** Low

### Evidence

Só `throttle:login` existe, com chave `login:{email}:{ip}`. O grupo `api` não
tem throttle (confirmado por `gatherRouteMiddleware`).

### Risk

Credential stuffing a partir de um IP tem cota nova para cada e-mail.
Endpoints autenticados não têm limite de abuso.

### Recommendation

Adicionar um limite por IP no login, independente do e-mail, e um limiter
padrão para as rotas autenticadas.

### Suggested phase

Hardening.

### Status (Fase 3.2)

**Status:** OPEN

**Nota:** Fora do escopo da Fase 3.2.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T02.

**Evidência ampliada:** o login do admin tem a mesma brecha. O
`Web\Admin\Auth\LoginRequest` limita 5 falhas com a chave
`admin-login:{email}|{ip}`, então um IP também ganha cota nova a cada e-mail.
E o `RateLimiter::hit()` é chamado sem decay, então a janela é o padrão de
60 segundos: 5 falhas por minuto (300 por hora) por conta, contra 6 a cada
30 minutos na API. A chave da API, além disso, diferencia maiúsculas
([FIND-027](#find-027--limiter-do-login-da-api-diferencia-maiúsculas-no-e-mail)).

Revisão de 2026-10-30: os dois logins também não compartilham contador
nenhum ([FIND-033](#find-033--login-do-admin-e-login-da-api-com-orçamentos-independentes)),
e falta o contador por identidade
([FIND-034](#find-034--sem-contador-por-identidade-independente-do-ip)). A
correção é um boundary único de proteção de credenciais (ADR-0013, itens 1
a 9) mais o limiter `authenticated` (itens 19 e 20).


### Status (P2.5-T02)

**Status:** RESOLVED (P2.5-T02)

**Resolution:** o login, no admin e na API, passa por
`App\Domain\IAM\Actions\VerifyLoginCredentials`, com três contadores
cumulativos e as mesmas chaves nas duas rotas: identidade + IP (5 a cada 30
min), identidade (20 por hora) e IP (100 por hora). Toda rota autenticada da
API e do admin tem `throttle:authenticated`, 120 requisições por minuto por
usuário (ADR-0013).

**Tests:** `tests/Feature/Security/LoginThrottleTest.php`;
`RouteCoverageTest` exige o limiter em toda rota autenticada nova.

---

## FIND-017 — `assigned_by` não é preenchido pela API

**Categoria:** Maintainability · **Severidade:** Low

### Evidence

`AssignProfilesToUser` usa `sync($ids)` sem atributos de pivot.
**Confirmado em execução**: `assigned_by` fica `null`. Só o seeder o
preenche.

### Risk

A relação `assignedBy`/`assignedProfiles` do model fica sem dados em uso
real. A informação existe em `audit_logs` (duplicada; veja FIND-002).

### Recommendation

Passar `assigned_by` ao `sync()` (`syncWithPivotValues`) a partir de um ator
explícito na Action.

### Suggested phase

Hardening.

### Status (Fase 3.2)

**Status:** RESOLVED

**Root cause:** A Action não recebia o ator.

**Resolution:** `AssignProfilesToUser` recebe `AuditContext` e grava `assigned_by` apenas nos perfis recém-anexados, preservando o autor original dos que já existiam.

**Tests:** `tests/Feature/Security/AuditIntegrityTest.php` (`records the assigning actor on the pivot`)

**Commit:** `6ba00f0` · testes em `e6e11c8`

---

## FIND-018 — Sinais de enumeração no login

**Categoria:** Security · **Severidade:** Low

### Evidence

- `LoginRequest` usa `exists:users`: para e-mail inexistente a validação para antes do `Hash::check`, e a resposta é mais rápida.
- `AuthController` responde `Account is inactive.` quando a senha está correta e a conta, inativa.

### Risk

Permite distinguir e-mails cadastrados por tempo de resposta e confirma
credenciais válidas de contas inativas. O rate limit reduz a escala.

### Recommendation

Remover `exists:users`, executar hash mesmo sem usuário e usar mensagem única
também para contas inativas.

### Suggested phase

Fase 5 (bom cenário de verificação para o Security Lab).

### Status (Fase 3.2)

**Status:** OPEN

**Nota:** Fora do escopo da Fase 3.2 (Fase 5).

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T02 (decisão de 2026-10-30). O login do
admin já responde igual para e-mail inexistente, senha errada e conta
inativa; falta a API.


### Status (P2.5-T02)

**Status:** RESOLVED (P2.5-T02)

**Resolution:** o `LoginRequest` da API não tem mais `exists:users`. A senha
é conferida por `Auth::guard('web')->validate()` com `is_active` nas
credenciais, dentro do `Timebox` de 200 ms do guard. E-mail inexistente,
conta inativa e senha errada recebem o mesmo 422 `Invalid credentials.` e o
mesmo tempo mínimo. **Contrato alterado:** `Account is inactive.` deixou de
existir.

**Tests:** `gives the same answer and the same wait…` (dataset com os três
casos, com `Sleep::assertSleptTimes`), `does not issue a token to an inactive
user`. Mutação pega: aceitar conta inativa.

---

## FIND-019 — Menu pode ser pai de si mesmo

**Categoria:** Maintainability · **Severidade:** Low

### Evidence

`MenuUpdateRequest` valida `parent_id` só com `exists:menus,id`.
**Confirmado em execução**: `PUT /menus/{id}` com `parent_id = id` retornou 200.

### Risk

Ciclos na hierarquia. Hoje a árvore carrega um nível, então não há loop; uma
árvore recursiva futura poderia não terminar.

### Recommendation

Proibir `parent_id` igual ao próprio ID e a descendentes.

### Suggested phase

Fase 4.

### Status (Fase 3.2)

**Status:** OPEN

**Nota:** Fora do escopo. Mitigação parcial: a nova árvore é montada a partir das raízes e nunca alcança nós de um ciclo, então não entra em loop. O dado inválido continua sendo aceito (Fase 4).

### Status (Fase 4.2)

**Status:** OPEN. Fora do escopo: a Fase 4.2 não criou tela de menus.

### Status (Fase 4.4)

**Status:** RESOLVED

**Root cause:** `parent_id` era validado só por existência; nada olhava a posição do novo pai na árvore.

**Resolution:** `MenuUpdateRequest` (API e admin) recusa como pai o próprio menu e qualquer descendente, em qualquer profundidade, com uma consulta recursiva (`Menu::isSelfOrAncestorOf`, CTE com `UNION`, que termina mesmo sobre um ciclo já gravado). No banco, o CHECK `menus_parent_not_self_check` recusa `parent_id = id`. Ciclos mais longos dependem de outras linhas, que um CHECK não vê; ficam na validação, e a árvore continua montada a partir das raízes. `null` passou a ser aceito para mover um menu para a raiz.

**Tests:** `tests/Feature/Admin/MenuManagementTest.php` (`Hierarchy`), pelos dois canais.

**Commit:** pending (Fase 4.4)

---

## FIND-020 — Respostas de autorização e de tokens inconsistentes

**Categoria:** Maintainability · **Severidade:** Improvement

### Evidence

- Negação por Policy: 404 em `index`/`show` (checagem manual no controller), 403 via FormRequest e `destroy`.
- `DELETE /tokens/{id}` responde 200 `Token revoked.` mesmo quando nenhum token é apagado.
- `TokenController` valida inline, sem FormRequest, e o parâmetro de rota `{token}` chega como `$tokenId`.
- Formato de resposta: `store` usa `response()->json(Resource::make(...), 201)` e devolve o objeto **sem** envelope; `show`/`update` retornam o Resource direto e devolvem `{"data": {...}}`. Confirmado comparando `json()` com `toResponse()`.

### Risk

Clientes não conseguem tratar erros de forma uniforme; a política de "não
revelar existência" é aplicada pela metade.

### Recommendation

Definir em ADR uma política de resposta (ex.: 404 para qualquer negação a
quem não tem acesso à área; 403 só para regras de instância) e centralizá-la,
por exemplo com `Response::denyAsNotFound()` nas Policies.

### Suggested phase

Hardening.

### Status (Fase 3.2)

**Status:** RESOLVED (parcial) · restante OPEN

**Resolution:** `DELETE /tokens/{id}` responde 404 quando o token não é do usuário ou não existe; a validação de tokens foi para `TokenStoreRequest`, e o parâmetro de rota passou a se chamar `$token`. A política de códigos foi documentada em [authorization.md](../security/authorization.md#códigos-de-resposta): 404 funcional, 403 contextual ou de ability, 409 invariante. Continuam abertos o envelope divergente de `store` e a negação manual em `index`/`show`.

**Tests:** `tests/Feature/Security/TokenAbilityTest.php` (`returns 404 when revoking a token…`)

**Commit:** `85ed964`, `6ba00f0` · testes em `e6e11c8`

### Status (Fase 4.2)

**Status:** sem mudança. A área administrativa não alterou envelopes JSON. Ela segue a mesma política de códigos: página 404 para negação funcional (o `CheckPermission` responde HTML fora da API) e 403 para regra contextual.

### Status (P2, passo 0)

**Status:** RESOLVED (parcial) · restante OPEN

**Resolution:** os cinco `store` da API v1 (users, profiles, menus, organizations e members) passaram a responder `Resource::make()->response()->setStatusCode(201)`, com o mesmo envelope `{"data": {...}}` de `show`/`update` ([ADR-0012](../architecture/decisions/ADR-0012-project-tree-tenant-integrity.md)). `POST /tokens` mantém `{token, message}`, porque não é um Resource. Continua aberta a negação manual em `index`/`show`.

**Tests:** `AuditIntegrityTest`, `OrganizationTest` e `OrganizationMembershipTest` leem `data.*` na resposta de criação.

**Commit:** pending (P2)

---

## FIND-021 — Lacunas de testes de segurança

**Categoria:** Testing · **Severidade:** Improvement

### Evidence

Veja [security-tests.md](../testing/security-tests.md#lacunas). Não há teste
para: abilities de token; login de conta inativa; token de usuário
desativado; revogação de token alheio; negação de `syncMenus`/`update` em
perfil de sistema; negação de sync para não-admin; listagem por `dev`; campos
extras via HTTP; contagem de linhas de auditoria; 401 nas rotas novas.
Todos os testes HTTP usam `actingAs()`, que não passa pelo token.

### Risk

Os FIND-001, FIND-002, FIND-003 e FIND-009 passaram pela suíte verde.

### Recommendation

Cada finding corrigido deve vir com um teste que falhe antes da correção.

### Suggested phase

Fase 5.

### Status (Fase 3.2)

**Status:** RESOLVED (parcial) · varredura de rotas OPEN

**Resolution:** Todos os itens listados na evidência ganharam teste com token real em `tests/Feature/Security/`, com exceção do teste de varredura de rotas. Veja [security-tests.md](../testing/security-tests.md#lacunas).

**Tests:** `tests/Feature/Security/*` (80 testes)

**Commit:** `e6e11c8`

### Status (Fase 4.2)

**Status:** RESOLVED

**Resolution:** `tests/Feature/Security/RouteCoverageTest.php` percorre as rotas registradas e aplica uma regra por área, sem depender da ordem do `route:list`. Na API, toda rota exceto login tem `auth:sanctum` e `token.ability`, e tem `permission:` ou está numa lista explícita de autoatendimento; nenhuma inicia sessão. No admin, toda rota está no grupo `web`, exige `auth` e `admin.access` conforme o papel e, se for de recurso, `permission:`. Além disso, visitante e `dev` são barrados em todas as rotas internas por requisição real. O teste falha quando se remove `admin.access` das rotas de usuários (verificado por mutação).

**Commit:** `8784171`

---

## FIND-022 — Documentação e histórico divergem do código

**Categoria:** Documentation · **Severidade:** Improvement

### Evidence

- O `README.md` descrevia o IAM como "Em construção". **Corrigido na Fase 3.1**, junto com a seção que aponta para `docs/`.
- O commit `7af2c02` menciona "sanctum spa", mas `statefulApi()` não está configurado.
- O stub `User::hasPermission()` ("Implementado na Fase 2, aqui é só stub") entrou no commit `0dc300f`. A lógica real foi implementada depois, no `CheckPermission` (`7af2c02`), e o stub nunca foi atualizado.

### Recommendation

Atualizar o comentário do stub ao tratar o FIND-007. Decidir em ADR se a
autenticação SPA por cookie será ativada (`statefulApi()`) ou abandonada, e
alinhar `config/sanctum.php` à decisão.

### Suggested phase

README: feito na Fase 3.1. Restante: junto com FIND-007 e antes da Fase 4.

### Status (Fase 3.2)

**Status:** RESOLVED (parcial) · decisão SPA OPEN

**Resolution:** O stub de `hasPermission()` foi substituído pela implementação real (FIND-007). A decisão sobre ativar ou abandonar a autenticação SPA por cookie continua pendente.

**Commit:** `2392411` · testes em `e6e11c8`

### Status (Fase 4.2)

**Status:** RESOLVED

**Resolution:** A decisão pendente foi registrada no [ADR-0009](../architecture/decisions/ADR-0009-web-session-and-bearer-adapters.md): a autenticação SPA por cookie não será usada. A área administrativa é Blade com sessão `web`, a API usa só Bearer e `statefulApi()` continua desligado. Um cookie de sessão real recebe 401 na API (verificado por HTTP), e `RouteCoverageTest` impede que uma rota da API passe a iniciar sessão.

**Commit:** `b9185b8` (ADR-0009) · teste em `8784171`

---

## FIND-023 — Análise estática ignorava os casts dos models

**Categoria:** Maintainability · **Severidade:** Improvement

### Evidence

Encontrado na Fase 5.1, ao tipar `SecurityTestRun`. O Larastan só lê o array
devolvido por `casts()` quando `parseModelCastsMethod` está ligado, e o
padrão é desligado. **Confirmado em execução** com `\PHPStan\dumpType()`:
`AuditLog::$meta` (cast `json`) era analisado como `string|null`, e os
atributos com cast para enum, como `string`.

### Current behavior

Todos os models que usam o método `casts()` eram analisados com o tipo cru
da coluna. `composer analyse` passava, mas sem enxergar os tipos reais.

### Risk

Sem risco de segurança. Erros de tipo em atributos com cast (tratar um enum
ou um array como string) não seriam detectados, e código correto com enums
era reportado como erro.

### Recommendation

Ligar `parseModelCastsMethod` no `phpstan.neon`.

### Status (Fase 5.1)

**Status:** RESOLVED

**Root cause:** Opção do Larastan desligada por padrão; o projeto usa o método `casts()` (Laravel 11+) em vez da propriedade `$casts`.

**Resolution:** `parseModelCastsMethod: true` em `phpstan.neon`. A análise do código existente continuou sem erros com os tipos reais.

**Tests:** `composer analyse` (0 erros).

**Commit:** `6d8ee6e`

---

## FIND-024 — Personas do Security Lab são contas administráveis

**Categoria:** Security · **Severidade:** Low

### Evidence

Registrado na Fase 5.2, ao reavaliar a decisão da 5.1 de manter as personas
em `users` ([ADR-0010](../architecture/decisions/ADR-0010-controlled-security-lab.md),
consequência negativa). `SecurityLabSeeder` cria Alice e Bob como linhas de
`users`: inativas, sem perfil, com senha aleatória e e-mail
`@security-lab.invalid`. Leitura do código: nada as distingue de uma conta
comum além desses valores. Elas aparecem em `/admin/users` e em
`GET /api/v1/users`, e as Policies de usuário as tratam como qualquer conta.

### Current behavior

Quem tem `users.update` pode ativar uma persona, trocar a senha dela e
atribuir perfis. Quem tem `users.delete` pode excluí-la: os documentos
sintéticos vão junto (cascade) e as execuções antigas ficam com o alvo nulo.

### Risk

Baixo. Uma persona ativada e com senha conhecida vira uma conta sem perfil:
autentica na API, só alcança o autoatendimento e não entra no admin. Dar um
perfil a ela exige o mesmo poder que já permite criar um usuário qualquer,
então não há escalação. O efeito prático é operacional: personas misturadas
aos usuários reais nas listagens e nas contagens, e um laboratório que deixa
de funcionar se alguém excluir uma delas (o seeder a recria).

A Fase 5.2 não aumentou a superfície: o teste de Mass Assignment escreve só
no documento sintético, nunca na persona.

### Recommendation

Decidir em ADR, numa fase de hardening, entre: (a) aceitar o risco como
está; (b) dar às personas uma identidade própria fora de `users`, o que
exige que as Policies do laboratório aceitem outro tipo de ator; (c) marcar
as personas no banco e fazer a regra valer nas Policies de usuário. Esconder
as personas só na interface não é opção: seria um filtro de tela sem regra
por trás, e a API continuaria listando.

### Status (Fase 5.2)

**Status:** OPEN (deferred)

Dívida conhecida e documentada, sem mitigação nova nesta fase.

---

## FIND-025 — Resultado da última execução não era filtrado por teste

**Categoria:** Maintainability · **Severidade:** Low

### Evidence

Encontrado na Fase 5.2, ao criar o segundo teste do laboratório.
`IdorTestController::show` buscava a execução recém-feita pelo id guardado
em flash (`security_run`) sem conferir o `test_key`. Com um teste só, não
havia o que confundir. Os dois testes usam a mesma chave de flash.

### Current behavior

Antes da correção, a execução de um teste, se consumida pela página do
outro (duas abas, ou uma requisição entre o POST e o redirect), seria
entregue à parcial errada. A parcial de Mass Assignment lê chaves de
`result_context` que uma execução de IDOR não tem.

### Risk

Sem risco de segurança: as duas páginas exigem a mesma permissão e a
execução não traz nada que o operator não possa ver. O efeito seria um
resultado incoerente ou um erro 500 numa situação rara.

### Recommendation

Consultar histórico e resultado pelo `test_key` da página.

### Status (Fase 5.2)

**Status:** RESOLVED

**Root cause:** A consulta do resultado foi escrita quando existia um único teste.

**Resolution:** Os dois controllers montam o histórico e o resultado a partir da mesma consulta, filtrada por `test_key`.

**Tests:** `MassAssignmentTestExecutionTest › keeps each test with its own history and its own result` (falha ao remover o filtro: mutação M7 da fase).

**Commit:** `588390a`

---

## FIND-026 — Bytes inválidos em UTF-8 num formulário viram erro 500

**Categoria:** Maintainability · **Severidade:** Low

### Evidence

Encontrado no checkpoint visual da Fase 4.4. **Confirmado em execução**: um
POST de formulário (`application/x-www-form-urlencoded`) com o texto em
Latin-1 em vez de UTF-8 chegou ao PostgreSQL, que recusou os bytes
(`SQLSTATE[22021]`, "sequência de bytes é inválida para codificação UTF8"),
e a resposta foi 500. Aconteceu ao criar perfil e menu, mas nada nas regras
de validação é específico dessas telas.

### Current behavior

Nem a validação nem um middleware conferem se a entrada é UTF-8 válido.
Corpos JSON não chegam a esse ponto: um JSON com bytes inválidos não é
decodificado e cai na validação como entrada vazia (422).

### Risk

Baixo. Navegadores enviam UTF-8; o caso exige um cliente que monte o corpo à
mão, e as rotas do admin estão atrás de sessão, permissão e CSRF. O efeito é
um erro de servidor no lugar de uma resposta de validação, e uma linha de
erro no log por requisição.

### Recommendation

Recusar entrada que não seja UTF-8 válido antes da validação (por exemplo,
um middleware no grupo `web` e no `api` que responda 400 ou 422), em vez de
uma regra por campo.

### Status (Fase 4.4)

**Status:** OPEN

Fora do escopo da fase, que não deveria mudar o tratamento de entrada de
todas as rotas. Registrado para hardening.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T04.

**Evidência ampliada:** não é só formulário. **Confirmado em execução**:
`GET /api/v1/organizations/{organization}/projects?search=%FF` com token
válido responde 500 (`InvalidArgumentException`, "Malformed UTF-8
characters"). A query string não passa pelo `json_decode`, então a API também
é afetada.

### Status (P2.5-T04)

**Status:** RESOLVED (P2.5-T04)

**Cause:** nenhuma camada conferia a codificação da query e do corpo; o
texto inválido seguia até o `whereLike` ou o `INSERT`, e o PostgreSQL o
recusava.

**Resolution:** `App\Http\Middleware\RejectInvalidUtf8`, no início dos
grupos `api` e `web` (antes da sessão, da autenticação, do binding e da
validação), responde **400**
`The request contains text that is not valid UTF-8.` quando uma chave ou um
valor da query ou do formulário, em qualquer nível de array, ou o corpo
bruto JSON não é UTF-8 válido. Arquivos enviados ficam de fora. O path já
era conferido pelo `ValidatePathEncoding` global do Laravel 13 (400
`Malformed URL.`), então o middleware não o repete. Verificado também com
o servidor real: `?search=%FF` passou de 500 a 400; acento e emoji seguem
com 200.

**Tests:** `tests/Feature/Security/MalformedInputTest.php`.

---

## FIND-027 — Limiter do login da API diferencia maiúsculas no e-mail

**Categoria:** Security · **Severidade:** Medium

### Evidence

`RateLimiter::for('login')` usa a chave `login:{email}:{ip}` com o e-mail
como veio na requisição. A coluna `users.email` é `citext`, então
`ADMIN@napi.dev` e `admin@napi.dev` são a mesma conta para o login, mas
contadores diferentes para o limiter. **Confirmado em execução**: 18 senhas
erradas contra a mesma conta, do mesmo IP, em três grafias do e-mail, e a
tentativa seguinte (quarta grafia, senha certa) respondeu 200, sem 429.

### Risk

O limite de 6 tentativas a cada 30 minutos por conta não vale: cada grafia
do e-mail tem cota própria, e um e-mail de `n` letras tem até `2^n` grafias.
A pré-condição é uma senha fraca o bastante para adivinhação online.

### Recommendation

Normalizar o e-mail na chave (minúsculas, como o login do admin já faz) e
somar o limite por IP do FIND-016.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T02.

Revisão de 2026-10-30 (ADR-0013, item 2): a normalização é só
`mb_strtolower`, o mesmo critério da comparação `citext`. O `transliterate`
que o login do admin usa hoje sai, porque juntaria e-mails distintos num
mesmo contador.


### Status (P2.5-T02)

**Status:** RESOLVED (P2.5-T02)

**Resolution:** as chaves usam o sha256 de `mb_strtolower(e-mail)`, o mesmo
critério do `citext`; o `TrimStrings` global já remove os espaços. O hash
também tira os e-mails do cache em texto claro.

**Tests:** `treats every spelling of an e-mail as the same identity`.
Mutação pega: chave sem normalização.

---

## FIND-028 — Rate limiting não é atômico entre requisições simultâneas

**Categoria:** Security · **Severidade:** Low

### Evidence

Leitura do código:

- `ThrottleRequests::handleRequest()` primeiro lê o contador
  (`tooManyAttempts`) e só depois incrementa (`hit`). Requisições que chegam
  no mesmo instante leem o mesmo valor antes de qualquer incremento e passam
  todas.
- O login do admin é pior: confere o limite, executa o `attempt` (bcrypt,
  dezenas de milissegundos) e só registra a falha depois. A janela de
  corrida é o tempo do hash.

O incremento em si é atômico no cache `database`: `incrementOrDecrement`
usa `SELECT ... FOR UPDATE` dentro de transação.

### Risk

Uma rajada concorrente ultrapassa a cota até o número de conexões
simultâneas. Reduz o efeito do limite no login, que é onde ele mais importa.

### Recommendation

Incrementar primeiro e decidir pelo valor que o incremento devolve
(`hit()` retorna o contador), em vez de ler e depois incrementar. No login
do admin, reservar a tentativa antes do hash e só limpar a chave da conta
no sucesso, nunca a do IP.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T02.

Revisão de 2026-10-30 (ADR-0013, itens 4 e 20): o login usa o
`RateLimiter::increment()` do framework, que a documentação do Laravel 13
indica para requisições simultâneas, em vez de uma subclasse do
`ThrottleRequests`. Nas rotas autenticadas fica o `throttle` padrão, e a
corrida é aceita: a ultrapassagem se limita às requisições simultâneas de um
usuário já autenticado, que não é superfície de força bruta. O finding fecha
pelo login, com essa exceção registrada.


### Status (P2.5-T02)

**Status:** RESOLVED (P2.5-T02), com a exceção registrada no ADR-0013
(item 20)

**Resolution:** o login reserva a tentativa com `RateLimiter::increment()`
antes do bcrypt e decide pelo valor devolvido. Nas rotas autenticadas fica o
`throttle` padrão, com a corrida aceita.

**Tests:** `decides on the value the atomic increment returns…`, com um mock
estrito do `RateLimiter`: qualquer leitura separada (`tooManyAttempts`,
`attempts`) quebraria a requisição. Mutação pega: ler antes de incrementar.
**Verificação manual:** 20 requisições simultâneas contra o PostgreSQL
(`php artisan serve` com 10 workers, cache `database`) para a mesma
identidade: 5 responderam 422 e 15 responderam 429.

---

## FIND-029 — 429 do login sai sem `Retry-After`

**Categoria:** Maintainability · **Severidade:** Low

### Evidence

O limiter `login` define `->response(fn () => response()->json(...))`. O
`ThrottleRequests` passa os headers calculados (`Retry-After`,
`X-RateLimit-*`) como argumento do callback, que os ignora. **Confirmado em
execução**: o sétimo login falho responde 429 com `Retry-After` ausente.

### Risk

O cliente não sabe quando tentar de novo e tende a repetir a requisição,
gastando a cota.

### Recommendation

Repassar `$headers` na resposta, ou remover o callback e usar o envelope
padrão do Laravel.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T02.


### Status (P2.5-T02)

**Status:** RESOLVED (P2.5-T02)

**Resolution:** `TooManyLoginAttemptsException::render()` responde 429 com
`Retry-After`, o maior tempo restante entre os contadores estourados. O
admin mostra os segundos no formulário.

**Tests:** `assertHeader('Retry-After', …)` com o tempo congelado: 1800 para
identidade + IP, 3600 para identidade, 60 nas rotas autenticadas.

---

## FIND-030 — Limites por IP dependem de proxies confiáveis não configurados

**Categoria:** Security · **Severidade:** Low

### Evidence

`bootstrap/app.php` não chama `trustProxies()`. O `$request->ip()` é o
endereço da conexão direta.

### Risk

Latente, porque não há deploy de produção. Atrás de um load balancer ou
proxy reverso, todos os clientes teriam o IP do proxy: um limite por IP
vira um limite global, e um atacante bloqueia o login de todos. Se, ao
contrário, `X-Forwarded-For` for aceito de qualquer origem, o atacante
escolhe o próprio IP a cada requisição.

### Recommendation

Declarar os proxies confiáveis por ambiente, sem padrão permissivo, e
documentar o requisito no deploy.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T02 (pré-requisito do limite por IP).


### Status (P2.5-T02)

**Status:** RESOLVED (P2.5-T02)

**Resolution:** `config/trustedproxy.php` com `TRUSTED_PROXIES`, lido pelo
fallback do próprio `TrustProxies` do Laravel. Sem a variável, nenhum proxy
é confiável e `X-Forwarded-For` é ignorado. Documentado no `.env.example` e
em `docs/security/authentication.md`.

**Tests:** `ignores X-Forwarded-For when no proxy is trusted`, `counts the
forwarded client IP behind a trusted proxy`.

---

## FIND-031 — Listas e senhas sem limite de tamanho na validação

**Categoria:** Security · **Severidade:** Low

### Evidence

- `AssignProfileRequest`: `profile_ids` é `['present', 'array']`, sem `max`,
  e `profile_ids.*` usa `exists:profiles,id`, que faz uma consulta por item.
- `TokenStoreRequest`: `abilities` não tem `max`; `abilities.*` usa
  `distinct`, que compara cada item com os demais.
- `password` não tem limite superior no login da API, no login do admin nem
  na criação de usuário. O bcrypt só considera os primeiros 72 bytes.

### Risk

Uma requisição autenticada com milhares de itens dispara milhares de
consultas ou comparações. Hoje só o `post_max_size` do PHP (8M no ambiente
de desenvolvimento) limita o tamanho.

### Recommendation

`max:` nas listas, do tamanho do domínio (o catálogo de abilities tem 3
itens), e um teto em `password`.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T03.

### Status (P2.5-T03)

**Status:** RESOLVED (P2.5-T03)

**Resolution:**

- `profile_ids` aceita no máximo 50 itens (`AssignProfileRequest`, também
  usado pelo admin); a regra `max` roda antes do `exists` de cada item.
- `abilities` aceita no máximo o tamanho do catálogo
  (`count(EnsureTokenAbility::ABILITIES)`, hoje 3), na API e no admin.
- `password` tem `max:255` no login da API, no login do admin, na
  confirmação de senha e na criação de usuário. Uma senha recusada aqui
  não chega à `VerifyLoginCredentials`: nem contador, nem bcrypt. O bcrypt
  só usa os primeiros 72 bytes; isso fica registrado, sem regra por bytes.
- Na revisão dos `max:`, os campos `email` (login da API e do admin,
  criação e edição de usuário) também ganharam `max:255`. Os demais campos
  de texto já tinham teto, e as listagens usam `per_page` fixo em 15, fora
  do controle do cliente.
- Acima de tudo isso, todo corpo dos grupos `api` e `web` tem teto de 64 KB
  (`LimitRequestBodySize`, 413), medido também quando não há
  `Content-Length`.

**Tests:** `tests/Feature/Security/InputLimitsTest.php`.

---

## FIND-032 — Tokens por usuário sem teto e listagem sem paginação

**Categoria:** Security · **Severidade:** Low

### Evidence

`POST /api/v1/tokens` não limita quantos tokens ativos um usuário pode ter,
e `TokenController@index` usa `->get()` sem paginação.

### Risk

A listagem cresce sem limite. E, sem teto, um limiter com o token como chave
seria contornado criando tokens novos; por isso o limiter das rotas
autenticadas tem de usar o usuário como chave.

### Recommendation

Paginar a listagem agora. O teto de tokens ativos por usuário fica para
depois (decisão de 2026-10-30).

### Status (análise do P2.5)

**Status:** OPEN. A paginação está no escopo do P2.5-T03; o teto fica
`DEFERRED`, e o finding deve fechar como RESOLVED (parcial).

### Status (P2.5-T03)

**Status:** RESOLVED (parcial, P2.5-T03). O teto de tokens ativos por
usuário continua `DEFERRED`.

**Resolution:** `GET /api/v1/tokens` pagina com 15 itens, mais recentes
primeiro, por `PersonalAccessTokenResource::collection()`, no mesmo envelope
(`data`, `links`, `meta`) das demais listagens. A tela `/admin/tokens`
(P2.5-T06) também pagina. Sem o teto, o limiter das rotas autenticadas
continua por usuário, não por token (ADR-0013, item 19).

**Tests:** `tests/Feature/Security/InputLimitsTest.php`
(`paginates the caller's tokens…`).

---

## FIND-033 — Login do admin e login da API com orçamentos independentes

**Categoria:** Security · **Severidade:** Medium

### Evidence

Leitura do código (revisão Admin × API de 2026-10-30):

- O login da API usa o limiter `login`, com chave `login:{e-mail}:{ip}` e
  cota de 6 a cada 30 minutos (`AppServiceProvider`).
- O login do admin usa `admin-login:{e-mail}|{ip}`, com 5 falhas e janela
  de 60 segundos (`Web\Admin\Auth\LoginRequest`).
- Os dois conferem a mesma senha da mesma conta, e nenhum contador é
  compartilhado.

### Risk

Alternando entre as duas rotas, um mesmo IP soma as duas cotas contra uma
conta: cerca de 300 tentativas por hora no admin e 12 na API, ou seja ~312
por hora. Cada adapter novo que confira senha somaria outra cota.

### Recommendation

Um único ponto de controle de tentativas, chamado por toda rota que confere
senha, com os mesmos contadores e o mesmo nome de chave, sem prefixo por
adapter. O mecanismo de autenticação continua separado (sessão no admin,
Sanctum na API).

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T02 (ADR-0013, itens 1 a 3).


### Status (P2.5-T02)

**Status:** RESOLVED (P2.5-T02)

**Resolution:** o `/admin/login` e o login da API chamam a mesma
`VerifyLoginCredentials`, com as mesmas chaves e cotas. O limiter `login` e
o `admin-login:` deixaram de existir.

**Tests:** `blocks the API login after failures on the admin form`, `blocks
the admin form after failures on the API login`.

---

## FIND-034 — Sem contador por identidade independente do IP

**Categoria:** Security · **Severidade:** Medium

### Evidence

Os dois logins limitam por `e-mail + IP`. O ADR-0013 na versão inicial
acrescentava um contador por IP, mas nenhum por identidade.

### Risk

Um ataque distribuído contra uma conta, trocando de IP a cada poucas
tentativas, não encontra limite: cada IP novo começa com cota cheia. É o
cenário típico contra contas privilegiadas conhecidas.

### Recommendation

Contador por identidade normalizada, independente do IP, cumulativo com o
de IP e o de identidade + IP. O custo é o bloqueio provocado: quem conhece o
e-mail pode manter a conta bloqueada. Aceito em 2026-10-30, com cota que
impede um único IP de esgotar o contador da identidade.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T02 (ADR-0013, itens 3 e 9).


### Status (P2.5-T02)

**Status:** RESOLVED (P2.5-T02)

**Resolution:** contador por identidade, 20 por hora, independente do IP e
que não zera no sucesso. O de identidade + IP (5 a cada 30 min) é o único que
zera.

**Tests:** `keeps limiting an account when the attacker rotates IPs`,
`resets only the identity + IP counter on success`. Mutação pega: zerar o
contador da identidade no sucesso.

---

## FIND-035 — Conta privilegiada troca a senha por token na API

**Categoria:** Security · **Severidade:** Medium

### Evidence

- `POST /api/v1/auth/login` emite, para qualquer conta ativa, um token com
  todas as abilities (`EnsureTokenAbility::ABILITIES`) e a expiração global
  de 7 dias (`config/sanctum.php`).
- A sessão do admin, aberta com a mesma senha, dura 120 minutos
  (`config/session.php`).
- Toda operação de IAM do admin (usuários, perfis, matriz de permissões,
  menus) também existe na API.
- A Fase 4.2 aceitou isso de propósito: "the same credentials already
  succeed on POST /api/v1/auth/login" (`Web\Admin\Auth\LoginRequest`).

### Risk

Uma conta privilegiada tem duas entradas por senha, e a da API entrega a
credencial mais forte: portador de 7 dias com todas as abilities, contra
uma sessão de 2 horas. Qualquer controle que o admin ganhar (reautenticação,
MFA) teria um desvio pela API.

### Recommendation

Senha de conta privilegiada só pelo `/admin/login`. Privilegiada é a conta
que entra na área admin, pela regra que já existe (`AdminNavigation::allows`,
sem flag nova). O login da API e o `POST /tokens` recusam essa conta. O token
dela nasce numa sessão do admin com reautenticação recente
(`password.confirm`), abilities escolhidas, expiração curta, revogação e
auditoria.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T06 (ADR-0013, itens 10 a 16). A recusa
na API entra junto com a emissão no admin, para que a API de IAM nunca fique
sem forma de autenticar.

### Status (P2.5-T06)

**Status:** RESOLVED (P2.5-T06)

**Cause:** o login da API emitia token para qualquer conta ativa, e a
Fase 4.2 tratava as duas entradas por senha como equivalentes.

**Resolution:**

- `App\Policies\PersonalAccessTokenPolicy::issueViaApi` recusa a conta
  privilegiada (`AdminNavigation::allows()`), com 403 e sem token, no login
  da API (depois da senha conferida) e no `POST /tokens` (pelo
  `TokenStoreRequest`).
- O token dessa conta nasce em `/admin/tokens`. Criar exige a senha
  confirmada há no máximo 5 minutos (`password.confirm`); a confirmação
  confere a senha pela `VerifyLoginCredentials`, com os contadores do
  login.
- A validade é de 1, 8 ou 24 horas, e o token aparece uma única vez, sem
  passar pela sessão.
- Emissão e revogação usam as Actions `IssueAccessToken` e
  `RevokeAccessToken`, as mesmas da API, auditadas por `token_created` e
  `token_revoked`.
- `sanctum:prune-expired --hours=24` está agendado diariamente.
- Os tokens de login já emitidos para contas privilegiadas não foram
  revogados por código: expiram no prazo global, em até 7 dias.

**Tests:** `tests/Feature/Security/PrivilegedTokenBoundaryTest.php`
(API), `tests/Feature/Admin/TokenManagementTest.php` (tela, confirmação,
orçamento compartilhado, exibição única) e `RouteCoverageTest` (rotas de
autoatendimento do admin).

---

## FIND-036 — Token derivado pode viver mais que o token de origem

**Categoria:** Security · **Severidade:** Low

### Evidence

`TokenStoreRequest` limita as abilities do token novo às do token que o
pede, mas não a expiração: `TokenController@store` usa
`now()->addDays(expires_in_days)`, até o teto global de 7 dias, sem olhar o
`expires_at` do token de origem.

### Risk

Um token de vida curta, inclusive um emitido no admin com expiração
reduzida, gera um token de 7 dias e estende a própria validade sem
reautenticação.

### Recommendation

Limitar o `expires_at` do token derivado ao `expires_at` do token que o
pede.

### Status (análise do P2.5)

**Status:** OPEN, no escopo do P2.5-T06 (ADR-0013, item 15).

### Status (P2.5-T06)

**Status:** RESOLVED (P2.5-T06)

**Cause:** a emissão ficava no controller e só conhecia o teto global; o
token que pede não entrava no cálculo. Limitar só pelo `expires_at` não
bastaria: o token de login nasce sem `expires_at` e vale até `created_at`
mais a expiração global.

**Resolution:** a emissão passa pela Action
`App\Domain\IAM\Actions\IssueAccessToken`, que limita o `expires_at` ao
menor valor entre o pedido, o teto global e a validade efetiva do token de
origem (o `expires_at` dele ou `created_at` + expiração global). Vale para
qualquer conta. O 201 devolve o `expires_at` real.

**Tests:** `tests/Feature/Security/PrivilegedTokenBoundaryTest.php`
(token de origem com `expires_at`, token de login sem `expires_at` e
pedido menor que a origem).

---

## FIND-037 — Rotas de storage fora dos limites de entrada

**Categoria:** Security · **Severidade:** Low

### Evidence

Encontrado no JUDGE do P2.5 com `php artisan route:list`. O disco `local`
de `config/filesystems.php` vinha do esqueleto do Laravel com
`'serve' => true`, o que registra `GET` e `PUT /storage/{path}`
(`storage.local` e `storage.local.upload`) **fora** dos grupos `api` e
`web`. Essas rotas não passam por `LimitRequestBodySize` nem por
`RejectInvalidUtf8`. O `PUT` grava `$request->getContent()` no disco.

### Risk

Baixo: as duas rotas exigem URL assinada com a `APP_KEY`, e nenhum código do
NAPI assina essas URLs. Mesmo assim, são superfície sem consumidor e fora do
gate, o que contraria o item 24 do ADR-0013 (rota fora dos limites só com
consumidor).

### Status (JUDGE do P2.5)

**Status:** RESOLVED (P2.5-T05)

**Resolution:** `'serve' => false` no disco `local`, com comentário. O
`RouteCoverageTest` ganhou a regra "toda rota, exceto `/up` e as de
desenvolvimento do Boost, roda `LimitRequestBodySize` e `RejectInvalidUtf8`
antes do binding". Uma rota nova fora dos grupos falha ali; a mutação
`'serve' => true` derruba o teste com `storage/{path} has no body limit`.

**Tests:** `tests/Feature/Security/RouteCoverageTest.php`
(`runs the body and UTF-8 limits on every route…`).

---

## FIND-038 — Seeder cria administrador com senha conhecida

**Categoria:** Security · **Severidade:** Medium

### Evidence

`database/seeders/UserSeeder.php`, chamado pelo `DatabaseSeeder`, cria
`admin@napi.dev` com o perfil `admin` e a senha `password`, e também
`dev@napi.dev` e `viewer@napi.dev` com a mesma senha. Nada impede rodar o
seeder fora do ambiente local: em produção o Artisan só pede confirmação, e
`--force` a dispensa (`migrate --seed --force` num deploy, por exemplo). Os
docs já dizem que essas senhas "não devem existir fora de ambiente local",
mas o código não garante isso.

### Risk

Um único `db:seed` num ambiente exposto cria um administrador com
credencial pública. A proteção de credenciais do P2.5 não ajuda: a primeira
tentativa já acerta. Pré-condição relevante (rodar o seeder fora do local),
por isso Medium.

### Recommendation

Garantir no código que contas de demonstração só existam onde podem existir:
o `UserSeeder` roda só em `local` e `testing`
(`app()->environment(['local', 'testing'])`) e falha em qualquer outro
ambiente. A conta inicial de um ambiente real deve vir de um comando próprio
que gera ou pede a senha. Decisão pendente do usuário; fora do escopo do
gate do P2.5, que trata de abuso das rotas.

### Status (JUDGE do P2.5)

**Status:** OPEN

### Status (2026-11-01)

**Status:** RESOLVED

**Cause:** a única barreira era a documentação; o `DatabaseSeeder` sempre
chamava o `UserSeeder`, e o Artisan em produção só pede confirmação, que o
`--force` dispensa.

**Resolution:** `UserSeeder::ENVIRONMENTS = ['local', 'testing']`. O seeder
lança `RuntimeException` em qualquer outro ambiente, mesmo chamado direto
(`db:seed --class=UserSeeder --force`), e o `DatabaseSeeder` só o inclui
nesses ambientes. Perfis e menus de sistema continuam sendo semeados em
todos. A lista de ambientes fica num lugar só.

**Follow-up:** um ambiente real ainda não tem como criar a primeira conta
administrativa. Isso fica para quando houver deploy: um comando próprio que
pede ou gera a senha. Não foi criado agora porque nenhuma fase o consome
(Engineering Gate).

**Tests:** `tests/Feature/DatabaseSeederTest.php`: em produção, `db:seed
--force` cria perfis e menus e nenhuma conta; o `UserSeeder` direto é
recusado; em `local`, as três contas existem. Duas mutações pegas (seeder
sem a trava; `DatabaseSeeder` chamando sempre).

### Hardening (2026-11-13)

A senha publicada foi removida do `UserSeeder`. Em `local` e `testing`, a
criação dos três usuários demo agora exige `NAPI_SEED_USER_PASSWORD`, lida por
`config/security.php`, sem fallback, com ao menos 12 caracteres e no máximo
72 bytes. O valor é hasheado
antes da persistência e o seeder aborta sem criar usuários quando a variável
está ausente ou fora do intervalo. `TestCredentialsTest` passou a varrer
também `database/seeders`, impedindo a reintrodução de credenciais literais.

### Deploy (2026-11-13)

O follow-up foi entregue por `napi:bootstrap-admin`. O comando lê nome, e-mail
e senha da configuração, exige senha com ao menos 12 caracteres e no máximo
72 bytes, cria a conta com o perfil de sistema `admin` e registra os eventos
do domínio. Um lock no perfil serializa primeiras inicializações concorrentes.
Se já existe administrador ativo, o comando não exige os segredos, não cria
outra conta e não troca a senha existente. Também recusa elevar uma conta
comum que já use o e-mail configurado. O entrypoint de produção executa o
comando após migrations e seed estrutural; o segredo inicial deve ser
removido do ambiente depois do primeiro login.

**Tests:** `tests/Feature/BootstrapAdministratorCommandTest.php`.
O seeder também passou a atualizar as contas demo existentes, permitindo
rotacionar imediatamente um hash criado antes deste hardening.

---

## FIND-039 — Campos longos do documento derrubam o import com 500

**Categoria:** Security · **Severidade:** Low

### Evidence

Encontrado no JUDGE do P3. O parser exigia `info.title` e `info.version`
não vazios e `openapi` no formato `3.(0|1).<dígitos>`, mas não limitava o
tamanho. As colunas da versão são `varchar(255)`, `varchar(100)` e
`varchar(20)`. Um título de 300 caracteres, um `info.version` de 150 ou um
`openapi` como `3.1.` seguido de 30 dígitos passavam pelo parser e
quebravam no INSERT: **500** em vez de 422.

### Risk

Baixo: não há vazamento nem estado parcial (a transação desfaz tudo), mas o
cliente recebe um erro de servidor por um documento inválido, a recusa não
entra na trilha e o log ganha um erro que não é do sistema.

### Status (JUDGE do P3)

**Status:** RESOLVED (P3-T06)

**Resolution:** o parser recusa título acima de 255 e `info.version` acima
de 100 caracteres (`mb_strlen`, como o PostgreSQL conta) com
`limit_exceeded`, e o patch do `openapi` aceita no máximo 9 dígitos
(`unsupported_version`).

**Tests:** `tests/Feature/ApiInventory/ApiSpecificationImportTest.php`
(três casos no dataset de recusas; `accepts a title of 255 characters,
counted in characters, not bytes`).

---

## FIND-040 — Tags PHP do YAML viram `null` em silêncio

**Categoria:** Security · **Severidade:** Low

### Evidence

Encontrado no JUDGE do P3. O `Yaml::parse($documento, 0)` não executa
`!php/const`, `!php/object` nem `!php/enum`, mas também não os recusa:
devolve `null` no lugar. Um documento com `x-leak: !php/const PHP_VERSION`
era aceito e importado. A decisão 14 do ADR-0014 pedia recusar tipo
inválido.

### Risk

Baixo: nenhuma constante, objeto ou enum chega ao sistema, e o original
guardado é o texto enviado. O problema é o documento aceito com um valor
diferente do escrito, contra o que o ADR decidiu.

### Status (JUDGE do P3)

**Status:** RESOLVED (P3-T06)

**Resolution:** `Yaml::parse()` com `Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE`;
as três tags viram 422 (`malformed`). A mutação que volta para a flag `0`
derruba os três casos.

**Tests:** `tests/Feature/ApiInventory/ApiSpecificationImportTest.php`
(`YAML PHP constant tag`, `YAML PHP object tag`, `YAML PHP enum tag`).

---

## FIND-041 — Chave gigante no contrato estoura o orçamento do import

**Categoria:** Security · **Severidade:** Low

### Evidence

Encontrado na medição do P3-T07; o comportamento é anterior a ele.
`validateTree()` monta o JSON pointer de cada nó filho, mesmo sem erro a
reportar. Uma chave enorme é copiada uma vez por filho: um JSON de 2 MB com
uma chave de 1 MB e 333 mil listas vazias é aceito em **25,2 s** (0,2 s com
200 KB, 2,4 s com 600 KB), contra o orçamento de 5 s do ADR-0014. Medido no
parser, na máquina de desenvolvimento, antes e depois do T07.

### Risk

Baixo: exige conta com `api_specifications.import`, é limitado a um import
por vez e a 30 por hora por organização (10 por usuário), e a produção tem
`max_execution_time` de 30 s. Ainda assim, uma requisição prende um worker
por dezenas de segundos.

### Recommendation

Guardar os segmentos do caminho e montar o pointer só ao lançar o erro, sem
mudar o contrato da API.

### Status

**Status:** RESOLVED (P3-T08, 2026-12-02)

**Resolution:** `validateTree()` leva os segmentos do caminho num array, e
`error()` monta o pointer só quando há erro. O mesmo documento passa de 25,8 s
para 0,37 s; 9.900 referências sob uma chave de 1 MB, de 1,52 s para 0,03 s.
Pointers e mensagens não mudaram.

**Tests:** `tests/Unit/Domain/ApiInventory/OpenApiParserTest.php` (`walks a
document with a huge key within the 5 second budget`; `reports the escaped
pointer of a nested error`, quatro casos). Cinco mutações, todas pegas.

---

## FIND-042 — Path longo derruba o import com 500

**Categoria:** Security · **Severidade:** Low

### Evidence

Encontrado no P3-T08; anterior a ele. O parser não limita o tamanho do path, e
o índice único `api_endpoints_identity_unique` inclui o template do path. Uma
entrada de B-tree do PostgreSQL vai até 2.704 bytes, depois de comprimida. Um
path de 3.001 caracteres pouco repetitivos quebra no INSERT (`54000`): **500**
em vez de 422. Um de 2.601 é aceito, e um repetitivo de 20 KB também, porque
comprime. A migration deixou `path` como `text` para "um valor longo não virar
500", mas o índice reintroduz o limite.

### Risk

Baixo, igual ao FIND-039: a transação desfaz tudo e nada vaza, mas o cliente
recebe erro de servidor e a recusa não entra na trilha.

### Recommendation

Limitar o path no parser (422, `limit_exceeded`, com pointer) abaixo do que o
índice aceita. Sugestão: 2.000 bytes, folgado para contratos reais.

### Status

**Status:** RESOLVED (P3-T09, 2026-12-02)

**Resolution:** `OpenApiParser` recusa path acima de 2.000 bytes com 422
(`limit_exceeded`), auditado (emenda do ADR-0014).

**Tests:** `OpenApiParserTest` (`limits a path to 2,000 bytes`) e
`ApiSpecificationImportTest` (`stores the longest accepted path even when it
does not compress`, contra o índice real; `refuses a path above 2,000 bytes…`).

---

## FIND-043 — Caractere NUL trunca textos e derruba a auditoria da recusa

**Categoria:** Security · **Severidade:** Low

### Evidence

Encontrado no P3-T08; anterior a ele. `\u0000` é UTF-8 válido, então o
`RejectInvalidUtf8` e o parser o aceitam, mas o PostgreSQL não guarda NUL em
texto: o driver corta o valor ali, e o `jsonb` recusa.

| Entrada | Resultado |
|---|---|
| path `/a\u0000b` no contrato | 201, e o inventário grava `/a` |
| paths `/a\u0000b` e `/a` juntos | 500 (`23505`): são distintos no parser e iguais no banco |
| `info.title` começando com `\u0000` | 201, com título vazio gravado |
| `operationId` `a\u0000b` | 201, grava `a` |
| documento recusado cujo pointer contém `\u0000` | 500 (`22P05`) em vez de 422, sem a recusa na trilha |
| `POST /projects` com nome `a\u0000b` | 201; a resposta traz o nome inteiro, que não é o gravado |

### Risk

Baixo: exige membro autorizado e só atinge o próprio tenant. Ainda assim, o
inventário pode divergir do contrato importado, e uma recusa escapa da trilha.
O P4 vai depender desse inventário.

### Recommendation

Recusar NUL na borda: no parser (422 auditado, com pointer sem o caractere) e
junto do middleware que já recusa UTF-8 inválido, para as demais entradas.

### Status

**Status:** RESOLVED (P3-T09, 2026-12-02)

O RED do T09 mostrou mais dois casos: senha com NUL em `POST /users` dava
**500** (o bcrypt recusa), e um byte NUL num comentário YAML dava 201 com o
`raw_document` cortado, diferente do hash gravado.

**Resolution:** o parser recusa (422, `malformed`, auditado) byte NUL no
documento e NUL em todo texto que o import grava; o pointer mostra o caractere
como `\u0000`. `RejectInvalidUtf8` recusa NUL em chaves e valores de query,
formulário e JSON (400, `The request contains a null character.`). NUL num
texto não projetado, como o `default` de um schema, continua aceito.

**Limite conhecido:** o `TrimStrings` global roda antes e já remove NUL das
pontas de campos comuns, como faz com espaços; o valor gravado é o mesmo da
resposta. Path da URL não precisa de checagem: todo parâmetro de rota é ULID
ou número, e o resultado é 404.

**Tests:** `OpenApiParserTest` (`rejects a null character in the text it
stores`, oito casos), `ApiSpecificationImportTest` (três casos na recusa
auditada) e `MalformedInputTest` (`A null character is refused with 400`).
Treze mutações nos dois arquivos, todas pegas.
