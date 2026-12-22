# P4 — Assessments

[← Produto](../README.md) · [Roadmap](../roadmap.md) · [ADR-0015](../../architecture/decisions/ADR-0015-assessment-lifecycle-and-scope.md) · [ADR-0012](../../architecture/decisions/ADR-0012-project-tree-tenant-integrity.md) · [P3](p3-api-inventory-openapi.md)

**Status:** em andamento · **JUDGE:** pendente (T08)

## Escopo

| Task | Entrega | Situação |
|---|---|---|
| T01 | ADR-0015 com lifecycle, escopo autorizado, checklist e permissões; seis decisões confirmadas pelo usuário em 2026-12-02 | concluída |
| T02 | tabela `assessments` (FKs compostas, CHECKs, triggers), model, enum e factory | concluída (2026-12-02) |
| T03 | transições por Actions e `napi_guard_assessment_history()` | concluída (merge do PR #11 em 2026-12-14) |
| T04 | permissões `assessments.*`, Policy e API | concluída (merge do PR #15 em 2026-12-15) |
| T05 | testes de lifecycle e isolamento | concluída (merge do PR #19 em 2026-12-17; fechamento aprovado pelo Owner em 2026-12-21) |
| T06 | autorização e escopo: cópia e confirmação por hash | concluída (merge do PR #22 em 2026-12-22, com os commits do algoritmo v1 e do v2; fechamento registrado em 2026-12-22) |
| T07 | checklist | — |
| T08 | JUDGE e documentação | — |

## T02 — Modelo (2026-12-02)

`assessments` liga um Environment a uma versão da especificação **da mesma
Application**, e o banco garante isso sem coluna nova no P3: três FKs
compostas e três `UNIQUE` nos alvos. Ainda não há rota, Action nem permission,
portanto nada na API muda.

| Regra | Onde |
|---|---|
| Environment e especificação da mesma Application; versão da especificação | FK composta |
| Criador, responsável, quem iniciou e quem encerrou são do mesmo tenant | FK composta, com `NULL` permitido até a transição |
| Vínculos e criador não mudam | `assessments_links_immutable` (função do P2) |
| Nenhum assessment é apagado | `assessments_never_deleted` (função do P3) |
| Início gravado por inteiro ou não gravado; `draft` sem escopo; `in_progress` e `completed` com escopo, responsável, autor, data e janela | `assessments_start_check` |
| Fim só em `completed` e `cancelled`, com autor e data | `assessments_finish_check` |
| Motivo só em `cancelled`, e sempre | `assessments_cancellation_check` |
| Janela termina depois de começar | `assessments_window_check` |

O que ainda **não** está garantido: a ordem das transições (por exemplo,
`completed` de volta a `in_progress`) e o congelamento do escopo depois do
início. É o trigger do T03; até lá nenhum código escreve nessas colunas.

`AssessmentIntegrityTest` tem 60 casos. Vinte e sete mutações (FKs, CHECKs,
triggers, `restrict` e fillable): vinte e seis pegas de primeira; "draft com o
início completo" sobreviveu, ganhou um caso e passou a ser pega. O rollback da
migration foi executado e refeito no banco de testes. Suíte completa: 973
testes (4.851 assertions), `composer lint` e `composer analyse` aprovados.

### Engineering Gate

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| `assessments` e `Assessment` | sim, é a fase | não | FK composta, CHECK | não se aplica | criados |
| `AssessmentStatus` | sim | não | enum e cast | não se aplica | criado, sem métodos: as transições são do T03 |
| Três `UNIQUE` em tabelas do P2 e do P3 | sim, alvos das FKs | não | — | não se aplica | criados |
| Trigger de vínculos e de DELETE | sim | funções do P2 e do P3 | trigger | não se aplica | reutilizadas |
| Coluna de tipo (`manual/automated/hybrid`) | não: só existe `manual` até o P10 | — | default em migration futura | não se aplica | não criada (decisão E) |
| `archived_at` e SoftDeletes | não: `cancelled` é o fim | `Archivable` | — | não se aplica | não usados |
| Relações de responsável, iniciador e encerrador | ainda não: sem consumidor | — | — | não se aplica | não criadas |
| DEFAULT de `status` no banco | não | — | `$attributes` do model | não se aplica | não criado; uma definição só |
| Índice por `status` | ainda não: sem consulta | — | — | não se aplica | não criado (T04 mede) |

Sem Abstraction Review: o primeiro caso de lifecycle por estados. O próximo
(findings, P5) dirá se algo se repete.

## T03 — Transições (2026-12-13)

Risco R3. Abordagem aprovada pelo Engineering Owner em 2026-12-13, nas
palavras do Owner: "Aprovo A1–A7, opção A, U1–U6 e aceito RK1–RK2 conforme
recomendado. Para RK2, fica explícito que tinker é uma interface operacional
privilegiada e não é considerado um entrypoint público da aplicação para fins
da GOVERNANCE §6.5. Em U5, aprovo deixar o tamanho máximo para o FormRequest
do T04. Durante QA/Engineering Assurance do T03, validar se "cancel exige
motivo" requer proteção adicional contra string vazia no domínio; não
inventar a regra sem novo finding/decisão." Os itens A1–A7 estão em
[DOMAIN_MODEL §3.5](../../../.engineering/architecture/DOMAIN_MODEL.md#35-assessments-in-progress)
e no [registro de decisões](../../../.engineering/management/GOVERNANCE.md#13-decision-log).
O ADR-0015 continua *Proposed*.

Depois da primeira revisão, o Engineering Owner decidiu U5 e o S2 da
Security Assurance, também em 2026-12-13, nas palavras do Owner: "U5/S2:
aprovo a opção (b) no P4-T03, com resposta 422 para motivo de cancelamento
vazio após `trim` e para `authorized_scope` semanticamente vazio no `start`.
A política geral de integridade para valores textuais não vazios no banco deve
virar finding separado; não ampliar o T03 com uma política global de CHECKs. S1
também deve virar finding separado e permanecer OPEN para decisão/hardening
futuro. Reconheço a limitação atual de que o papel runtime, por ser owner das
tabelas, pode alterar/desabilitar triggers, mas não estou registrando isso como
risco permanentemente aceito. A eventual separação entre papel de
migration/DDL e papel runtime deve ser analisada em task própria. Registre
também o `TokenManagementTest` instável como finding independente, sem
bloquear o P4-T03, desde que não haja evidência de relação causal com esta
implementação. Proceda com o ciclo curto Backend Engineer → Quality Engineer →
Engineering Assurance → Security Assurance e um novo commit na mesma branch.
Não reescreva `c22ff5f`." Os findings são
[ENG-FIND-038](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-038)
(texto não vazio no banco),
[ENG-FIND-039](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-039)
(S1, papel runtime dono das tabelas) e
[ENG-FIND-040](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-040)
(`TokenManagementTest` instável), os três OPEN.

Três Actions, sem rota, permission nem Policy (T04):

| Action | De → para | Grava | Evento |
|---|---|---|---|
| `StartAssessment` | `draft` → `in_progress` | cópia do escopo, da referência e do responsável do Environment; quem iniciou e quando | `assessment_started` (ambiente, versão, janela; nunca o escopo) |
| `CompleteAssessment` | `in_progress` → `completed` | quem encerrou e quando | `assessment_completed` |
| `CancelAssessment` | `draft` ou `in_progress` → `cancelled` | quem encerrou, quando e o motivo; o início, se houve, fica | `assessment_cancelled` (nunca o motivo) |

| Regra | Onde |
|---|---|
| Só os pares do lifecycle; `completed` e `cancelled` são finais (A1) | `AssessmentStatus::canTransitionTo()` nas Actions (409) e o trigger |
| `cancel` exige motivo (A2); motivo vazio depois do `trim()` é 422, e o motivo válido é gravado como veio (U5/S2) | parâmetro obrigatório e `CancelAssessment`, antes de qualquer lock ou leitura; o `assessments_cancellation_check` exige só `NOT NULL` e ainda aceita motivo em branco ([ENG-FIND-038](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-038)) |
| `start` com `authorized_scope` do Environment vazio depois do `trim()` é 422 (U5/S2) | `StartAssessment`, lido da linha travada do Environment, depois do responsável e antes da cópia; o banco não tem CHECK (ENG-FIND-038) |
| Ancestral arquivado (Project, Application, especificação ou Environment) congela as três transições; restaurar libera (A3, U3) | `AssessmentLock`, com as exceções de lifecycle de cada modelo (409) |
| Responsável do Environment com membership ativa para iniciar (A3, U2) | `StartAssessment`, relido em `FOR SHARE` (409) |
| Janela obrigatória para iniciar, com as duas pontas incluídas (decisão C, U1); concluir e cancelar não olham a janela | `StartAssessment` (409) |
| Ordem dos locks: Project, Application, especificação e Environment em `FOR SHARE`, o assessment em `FOR UPDATE`, o responsável em `FOR SHARE` no `start` (A6) | `AssessmentLock` |
| Linha final não muda; nenhum par fora do lifecycle, inclusive `draft → completed` num só UPDATE; fora de `draft`, escopo, referência, responsável, janela, autor e data do início congelados (A4) | trigger `assessments_history_guard`, só em UPDATE |
| Auditoria na transação da Action (A7, ADR-0005) | eventos `Auditable` síncronos |
| `start` e `complete` sem entrada pública até o T06 e o T07 (GOVERNANCE §6.5) | `AssessmentEntrypointTest` |

Questão OPEN, resposta do Owner (opção A): o `start` interno copia o escopo,
a referência e o responsável **atuais** do Environment sob o lock dele, sem a
confirmação por hash. O T06 acrescenta o argumento do hash, o 409 quando não
confere e o SHA-256 no `assessment_started`.

### Prova de que `start` e `complete` não são alcançáveis

- `php artisan route:list`: 106 rotas, nenhuma de assessment.
- Busca por `StartAssessment|CompleteAssessment|CancelAssessment` em `app`,
  `routes`, `database`, `resources`, `config` e `bootstrap`: só as próprias
  classes.
- `AssessmentEntrypointTest`: varre `app`, `routes`, `bootstrap`, `config`,
  `resources` e `database` e falha se `StartAssessment` ou
  `CompleteAssessment` aparecer fora da própria classe (controllers,
  comandos, jobs, listeners, Policies, seeders, factories, rotas e closures,
  views, migrations). Sondas: uma referência num controller, num seeder e
  numa rota em `routes/api.php` derrubaram o teste; as sondas foram
  removidas. O teste de arquitetura do Pest (U7) também pegava o controller
  e o seeder, mas não lia as rotas, e a memória que reteve fez a suíte
  estourar os 128M padrão do PHP; ficou a varredura, o fallback previsto.
  Tirar essa guarda muda a expectativa de um teste e exige aprovação do
  Owner (GOVERNANCE §6.4).
- Tinker não conta como entrada pública (decisão do Owner, RK2).

### Validação

| Teste | Casos | O que prova |
|---|---|---|
| `Unit/.../AssessmentStatusTest` | 16 | a matriz de transições do enum, escrita à mão |
| `AssessmentTransitionTest` | 67 | as três Actions: caminhos felizes com auditoria exata; motivo `""`, `"   "` e `"\n\t"` recusado com 422 em `draft` e em `in_progress`, sem gravar nem auditar; motivo em branco num assessment `completed` também é 422, não 409 (a checagem vem antes do estado); motivo válido com espaços em volta gravado como veio; escopo do Environment `""`, `"   "` e `"\n\t"` (gravado por `DB::table`) recusado com 422 no `start`, com o Environment já carregado com o escopo válido; a cópia lida da linha travada do Environment, não do modelo já carregado; ator com membership em outra organização também; as 8 transições proibidas (409, nada gravado, nada auditado); janela ausente, fora e nas pontas; responsável inativo; os 4 ancestrais arquivados × 3 transições e o restore; concluir e cancelar depois da janela; editar o Environment depois do início; ordem e modo dos locks pelo query log; rollback quando a auditoria falha; outro tenant e ator sem membership |
| `AssessmentHistoryGuardTest` | 27 | o trigger por SQL direto, sempre com colunas que os CHECKs aceitam: pares aceitos, `draft → completed` e `in_progress → draft` recusados, 10 alterações de linha final, as 7 colunas congeladas, o congelamento no mesmo UPDATE que encerra, `draft` e título editáveis; SQLSTATE `55000` |
| `AssessmentEntrypointTest` | 1 | nenhuma referência a `start` e `complete` fora das próprias classes |

O `AssessmentIntegrityTest` do T02 (60 casos) passa sem alteração. Suíte
completa, depois da rodada 3: 1.084 testes (5.197 assertions); `composer lint` e
`composer analyse` aprovados. Uma execução anterior teve uma falha fora do escopo,
`TokenManagementTest` "spends the login budget…", que espera "1800 segundos"
sem congelar o relógio e recebeu "1799"; passou ao ser repetida
([ENG-FIND-040](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-040)).

Migration no `napi_test`: `migrate:fresh` (função e trigger presentes),
`migrate:rollback --step=1` (os dois somem), `migrate` (voltam). O
`migrate:fresh --seed` pela linha de comando pede `NAPI_SEED_USER_PASSWORD`,
que o ambiente de teste não define; a suíte semeia com senha aleatória.

Concorrência, verificada à mão com dois processos no `napi_test` (não dá para
testar com `RefreshDatabase`): com um `start` segurando a transação por 5 s,
um segundo `start` esperou 2,9 s e recebeu 409 (um evento de auditoria só); uma
edição do Environment pelo `UpdateEnvironment` esperou 3 s, e o assessment
ficou com o escopo anterior.

Mutações, cada uma aplicada e revertida por script, com a suíte do arquivo:

| Mutação | Resultado |
|---|---|
| Trigger sem a regra da linha final | pega (10 casos) |
| Trigger aceita `in_progress → draft` | pega |
| Trigger aceita `draft → completed` | pega |
| Trigger congela só quem continua em `in_progress` | pega: o UPDATE que encerra e muda o escopo |
| Trigger sem cada uma das 7 colunas congeladas | pega, as 7 |
| Cada Action sem a checagem de estado | pega, as 3 (o trigger recusaria, mas com `QueryException`, não 409) |
| `start` sem a checagem de janela ausente; sem a de janela; com as pontas excluídas | pega, as 3 |
| `start` sem conferir o status do responsável | pega |
| `start` sem copiar a referência | pega |
| Auditoria do `start` depois do commit (`DB::afterCommit`) | pega: o rollback quando a auditoria falha |
| Motivo no `meta` do cancelamento; escopo no `meta` do início | pega, os 2 |
| Sem a checagem de arquivado de cada ancestral (inclusive no `ProjectTreeLock`) | pega, os 4 |
| Especificação sem lock; assessment em `FOR SHARE`; responsável sem lock | pega, os 3 |
| Enum: `draft` pode concluir; `in_progress` não pode cancelar | pega, os 2 |
| `start` copia do Environment carregado antes do lock (`$assessment->environment`) | pega (revisão 1, O1) |
| Busca da membership do ator sem `whereBelongsTo($organization)`, em cada Action | pega, as 3: ator com duas memberships, `sole()` acha 2 registros (revisão 1, O2) |
| Assessment sem `whereBelongsTo($organization)` | **não pega**, como previsto: o `ProjectTreeLock` recusa o outro tenant antes, e o `whereBelongsTo($environment)` mantém a consulta no tenant. Defesa em profundidade |
| `cancel` sem a checagem de motivo vazio (G1) | pega, 6 casos (rodada U5/S2) |
| `start` sem a checagem de escopo vazio (G2) | pega, 3 casos |
| `cancel` grava o motivo com `trim()` (G3) | pega: o motivo válido com espaços em volta |
| `cancel` compara `$reason === ''`, sem `trim()` (G4) | pega, 4 casos (`"   "` e `"\n\t"`) |
| `start` compara o escopo `=== ''`, sem `trim()` (G5) | pega, 2 casos |
| `cancel` checa o motivo dentro da transação, depois do estado (E1) | pega (rodada 3, EA): o motivo em branco num `completed` |
| `start` checa o escopo do Environment carregado antes do lock, `$assessment->environment` (E2) | pega (rodada 3, EA), 3 casos; antes de o teste carregar o Environment, sobrevivia |

### Engineering Gate

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| `napi_guard_assessment_history()` e `assessments_history_guard` | sim: ordem e congelamento valendo contra SQL direto | em parte: as funções `napi_prevent_*` congelam sempre, não por estado | trigger | não se aplica | criados, em migration nova (a do T02 é imutável) |
| `AssessmentStatus::canTransitionTo()` | sim: uma fonte em PHP para a matriz | o enum, sem métodos | `match` | não se aplica | criado |
| `AssessmentLifecycleException` | sim: 409 de transição, janela e responsável | exceções de lifecycle por domínio | `DomainException` com `render` | não se aplica | criada |
| `StartAssessment`, `CompleteAssessment`, `CancelAssessment` | sim, um caso de uso cada (ADR-0007) | não | transação e locks | não se aplica | criadas |
| `AssessmentLock` | sim: a mesma ordem de locks nas três Actions | `ProjectTreeLock` cobre Project e Application; estendê-lo faria Projects depender de ApiInventory | — | não se aplica | criado; aplica o padrão do `ProjectTreeLock`, não generaliza |
| Três eventos `Assessment*` | sim (ADR-0005) | não | `Auditable` e listener síncrono | não se aplica | criados |
| `AssessmentEntrypointTest` | sim, a prova do §6.5 | não | — | não se aplica | criado como varredura: o teste de arquitetura do Pest (U7) cobria só classes e reteve memória suficiente para a suíte estourar os 128M padrão do PHP |
| Pacote de máquina de estados, tabela de transições | não (ADR-0015, item 7 e Rationale) | `audit_logs` | enum | não se aplica | não criados |
| DTO, FormRequest, Policy, rotas, permissions | não antes do T04 | — | — | não se aplica | não criados |
| Relações de responsável, iniciador e encerrador; `isFinal()` | não: sem consumidor | — | — | não se aplica | não criados |
| Checagem de texto vazio depois do `trim()` no `cancel` e no `start` | sim, decisão do Owner (U5/S2) | o padrão: `ValidationException::withMessages` no `UpdateEnvironment` | `trim()` | não se aplica | criada nas duas Actions, sem classe nova |
| Guarda de INSERT; CHECK contra texto em branco | não: RK1 aceito; a política de CHECKs é outro finding (U5/S2) | — | — | não se aplica | não criados (RK1; ENG-FIND-038) |

Sem Abstraction Review: o `AssessmentLock` reaplica um padrão existente e o
lifecycle por estados ainda tem um caso só.

### Resíduos e pontos abertos

- **RK1, aceito pelo Owner em 2026-12-13:** o trigger cobre UPDATE. Um INSERT
  direto cria uma linha em qualquer estado que os CHECKs aceitem; as
  factories dependem disso.
- **RK2, aceito pelo Owner em 2026-12-13:** tinker é uma interface
  operacional privilegiada, não uma entrada pública para o §6.5. Por ele, as
  Actions são chamáveis; o banco (CHECKs e trigger) continua valendo, mas a
  pré-condição do T06 e do T07 não.
- **RK3, concluído pela Engineering Assurance na revisão 1:** o
  `AssessmentLock` aplica o padrão do `ProjectTreeLock` (ancestrais em
  `FOR SHARE`, alvo em `FOR UPDATE`) e não o generaliza; o §5.2 da governança
  se mantém.
- **RK4:** concorrência real verificada só à mão (acima).
- **U5/S2, decidido pelo Owner em 2026-12-13 (opção b):** antes,
  `CancelAssessment` aceitava `""` e `"   "` como motivo, e o banco também,
  por SQL direto. Agora as Actions respondem 422 ao motivo vazio depois do
  `trim()` e ao `authorized_scope` vazio depois do `trim()` no `start`. O
  banco não mudou: o `assessments_cancellation_check` exige só `NOT NULL`, e
  `environments.authorized_scope` não tem CHECK; a política de texto não vazio
  no banco é o
  [ENG-FIND-038](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-038),
  OPEN. Por SQL direto, um motivo em branco continua possível: um UPDATE
  para `cancelled` com `""` passa pelo trigger e pelo CHECK (ENG-FIND-038),
  e um INSERT direto já nasce assim (RK1).
- **UNKNOWN:** o `trim()` do PHP remove espaço, tab, quebra de linha, `\0` e
  `\x0B`, não o NBSP nem outros espaços Unicode; um motivo só de NBSP passa
  pela Action. Por HTTP, o `TrimStrings` usa `Str::trim()`, que remove o
  NBSP, e o mesmo valor chega vazio e é recusado: as duas camadas divergem
  (ENG-FIND-038, para a decisão do Owner). Estender a regra seria regra nova,
  não decidida.
- **S1, OPEN
  ([ENG-FIND-039](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-039)):**
  o papel runtime é dono das tabelas e pode desabilitar o trigger do
  histórico e o append-only de `audit_logs`. O Owner reconhece a limitação
  sem aceitá-la como risco permanente; a separação dos papéis de DDL e de
  runtime fica para task própria.
- **U4:** o título continua editável depois do `draft` no banco. O T04 decidiu a regra na Action (T6, abaixo); o banco continua sem congelá-lo (ENG-FIND-043).


## T04 — API e Policies (2026-12-15)

Abordagem aprovada pelo Engineering Owner em 2026-12-15, antes da
implementação (R3: semântica de autorização, tenancy e contrato público). O
texto do Owner está no §13 de
[GOVERNANCE.md](../../../.engineering/management/GOVERNANCE.md#13-decision-log).
Nenhuma migration; `composer.json`, `composer.lock` e `package.json` intactos.

### Decisões (T1 a T10)

| # | Decisão |
|---|---|
| T1 | Cinco rotas: criar, listar, mostrar, `PATCH` e `cancel`. Cinco permissions: `assessments.view`, `create`, `update`, `cancel` e `cancel_own`. `start` e `complete` não têm rota nem permission até a task que os expõe (§6.5 da governança). |
| T2 | `cancel` segue `archive_own`: a rota exige `assessments.cancel_own` (os três papéis); a Policy aceita `assessments.cancel` (owner e manager) ou `cancel_own` quando `created_by_membership_id` é a membership de quem chama. O member tem view, create, update e `cancel_own`. |
| T3 | 404 na camada de permissão e de tenant (tenant estrangeiro, recurso fora do escopo, falta de permissão funcional); 403 quando a Policy contextual nega um recurso que o caller podia alcançar; 409 para estado inválido (`AssessmentLifecycleException` e ancestrais arquivados); 422 para validação. **Resolve a divergência com a leitura literal do item 19 do ADR-0015 (Proposed).** |
| T4 | Rotas rasas (item 20): `POST` aninhada no Environment; `GET` lista, `GET` e `PATCH` por id, `POST .../cancel`, todas sob `/organizations/{organization}`. `{assessment}` é limitado à organização (relação `Organization::assessments`). Filtros `status`, `environment`, `application`; id de outro tenant dá lista vazia. 15 por página, envelope `{data, meta}`, do mais novo ao mais antigo (`created_at`, depois `id`). |
| T5 | Criação: `title` (obrigatório, até 150), `api_specification_version_id` (versão de uma especificação **da mesma Application e organização**, senão 422), janela opcional com `authorized_until` depois de `authorized_from`. Project, Application, Environment e especificação ativos, senão 409. Nasce `draft`, com a membership de quem cria. Environment e versão não mudam depois e o `PATCH` não os aceita. |
| T6 | `PATCH` edita título e janela só em `draft`; fora dele, 409 lançado na Action. Sem migration: o banco não congela `title` (ENG-FIND-043). |
| T7 | `title` até 150 e `cancellation_reason` até 2000. O 2000 é decisão explícita do Owner para o contrato do T04, não consequência do schema (coluna `text`). |
| T8 | Em `draft`, o `show` traz o `authorized_scope`, a `authorization_reference` e o responsável **atuais** do Environment; depois do `start`, a cópia do próprio assessment (item 10). Sem hash (T06). `cancellation_reason` aparece no resource. Um rascunho cancelado antes do início mostra escopo, referência e responsável `null`, pois a cópia nunca foi gravada. |
| T9 | `assessment_created` e `assessment_updated` na transação da Action, como `environment_updated` (só nomes de campos). `cancellation_reason` nunca entra na trilha; `notes` é o campo do checklist do T07 (ADR-0015, item 21), que o T04 não tem. |
| T10 | Sem migration de índice; medição abaixo. |

Leituras do Engineering Manager (EM) dentro das decisões, sem regra de produto
nova e que não são decisões do Owner:

- **Leitura do EM, rodada 2 (não é decisão do Owner):** o texto aprovado de T5
  tem duas cláusulas em conflito: "a versão da especificação (obrigatória, de
  uma especificação ativa da mesma Application; se não for, 422)" e "Exige
  Project, Application, Environment e especificação ativos; se não, 409". O EM
  resolveu o conflito dentro do texto aprovado a favor do 409, pelos itens 5 e
  9 do ADR-0015 e pelo precedente A3 (ancestral arquivado congela com 409): a
  especificação **arquivada** é 409, e o 422 vale só para versão de outra
  Application, de outro tenant ou inexistente. O Owner é informado na entrega e
  pode mudar (uma condição em `CreateAssessment`).
- **Leitura do EM, rodada 2, sob o API_CONTRACT (datas em ISO-8601 UTC):** a
  janela aceita ISO-8601 com offset e vale pelo **instante**. O `after:` do
  FormRequest compara os instantes com offset da entrada original; depois o DTO
  converte para UTC, a `UpdateAssessment` confere a ordem de novo contra o valor
  guardado e o banco grava o mesmo instante. Sem offset, a data é lida como UTC,
  o fuso da aplicação.
- **Leitura do EM, rodada 4 (limite técnico de entrada):** depois da conversão
  para UTC, o instante tem de estar entre `0001-01-01T00:00:00Z` e
  `9999-12-31T23:59:59Z`; fora disso, 422 com erro no campo, no `POST` e no
  `PATCH` (regra `StorableInstant`). Sem isso, o PostgreSQL (ano 0) e o cast do
  Eloquent (ano 10000) davam 500.
- **Leitura do EM, rodada 5 (limite técnico de entrada, sob o API_CONTRACT):**
  `authorized_from` e `authorized_until` aceitam só ISO-8601: a data
  `YYYY-MM-DD` ou o `YYYY-MM-DDTHH:MM:SS`, com fração opcional e `Z`, `±HH:MM`
  ou nenhum offset (lido como UTC), em data real do calendário. Ano de cinco
  dígitos, `@timestamp`, texto livre e separador por espaço dão 422; antes, a
  regra `date` os aceitava e deslocava o instante em silêncio (`99999-01-01`
  virava 2009-01-01T00:00Z). A API ainda não foi publicada, então não há
  cliente a quebrar.
- **Leitura do EM, rodada 7 (limite técnico de entrada):** o valor da janela
  tem de ser string JSON (número, decimal e booleano dão 422), pela regra
  `string` e pela própria `StorableInstant`, e o offset tem horas 00-23 e
  minutos 00-59 (`+24:00` dá 422, fora da RFC 3339). Antes, um número passava
  pela `date`, era convertido em texto pelo DTO e lido pelo PHP: `999912312400`
  dava 500 (ano 10000) e `202601011260` gravava o ano 1260. Também na rodada 7,
  `AssessmentLifecycleException` entrou no `dontReport`, como as demais 409 de
  domínio, para que um member não encha o log com traces.
- A listagem usa o mesmo resource do `show`, com o Environment em eager load
  para os rascunhos; o `authorized_scope` aparece nela para quem já lê o
  Environment (`environments.view` é de todos os papéis; vale enquanto isso
  for verdade).
- T8: um rascunho **cancelado antes do início** mostra `authorized_scope`,
  referência e responsável `null` (a cópia do assessment, que nunca foi
  gravada), não os do Environment; o escopo atual só aparece enquanto o status é
  `draft`.

### Verificação adversarial

Cada decisão foi contestada por ao menos um cenário concreto, em teste Pest
com token bearer real (`tests/Feature/Assessments/AssessmentApiTest.php`,
salvo indicação).

> **Correção (P4-T05, 2026-12-17).** A frase acima não valia para todas as
> linhas. Algumas linhas de QE, EA e SA registravam sondagens feitas durante
> as revisões, sem teste versionado: token só `read` ou só `write`, 401 sem
> token, id que não é ULID, `page=99`, `per_page`, `page=abc`, `DRAFT` e
> `status[]`, 150 emojis e 151 "é", `show` sob Environment arquivado e member
> cancelando o assessment já cancelado de um colega. O T05 converteu essas
> sondagens em testes (P1 a P7 e G5, abaixo). Continuam como sondagem, sem
> teste versionado, também depois do T05 (achado EA-2 da Engineering
> Assurance): T3 (SA), token só de escrita cancelando o rascunho de um colega
> (os testes de token só `write` cobrem apenas GET); T2 (SA), membro das
> organizações A e B julgado pela membership da organização da URL no
> `cancel_own` (só a Action tem teste); T4 (SA), valores extremos de `page`,
> coberto em parte (sem `page=0`, `-1` ou `page[]`). As linhas de mutação, a
> medição do T10 e o resíduo de concorrência não são testes. As demais linhas
> não foram reauditadas uma a uma.

| Decisão | Cenário adversarial | Resultado (teste) | Por que a opção se mantém | O que faria escolher a alternativa |
|---|---|---|---|---|
| T1 | `POST .../start` e `.../complete` no assessment de um owner; `DELETE`; varredura das rotas com "assessments" | 404, 404, 405, e só as cinco rotas existem (`has no start, complete or delete route`); `AssessmentEntrypointTest` segue verde | §6.5 e decisão do Owner de 2026-12-06: nada alcançável antes do T06 e do T07 | a integração do T06 e do T07, com aprovação do Owner para alterar o teste de entrada |
| T1, T2 | matriz por papel, incluindo `start` e `complete` | `grants view, create, update and cancel_own to every role...`; `OrganizationRoleTest` (cinco linhas e o catálogo exaustivo) | catálogo explícito, sem herdar grant pela lista de exclusões | decisão de produto de dar `cancel` ao member |
| T2 | member cancela o assessment de outro member (com motivo válido e com motivo em branco) | 403 e nada muda (`answers 403 to a member cancelling another member's assessment...`) | mesmo padrão de `archive_own`; quem criou governa o que criou | uma permission única `cancel`: o member perderia o cancelamento do próprio rascunho |
| T2 | owner e manager cancelam o de outro | 200 (`lets an owner and a manager cancel any assessment...`) | ADR-0015, item 18 | dar o cancelamento de qualquer assessment só ao owner, se o manager não for de confiança para isso; nada nos dados atuais indica |
| T3 | assessment da org B pela URL da org A (`show`, `PATCH`, `cancel`), com o token do owner de A e com o do owner de B | 404 nos seis (`returns 404 for an assessment of another organization on every route`); idem sem membership e administrador global (`returns 404 to a non-member and to a global administrator`) | tenant estrangeiro não revela existência (ADR-0006, ADR-0011) | 403 em vez de 404 para tenant estrangeiro, se o produto abrir mão de esconder a existência; contraria o ADR-0006 e não há pedido |
| T3 | Policy sem o route binding, com assessment de outro tenant; ambiente fora da cadeia | `denies an assessment of another organization in the policy...`, `refuses an environment outside the given chain...` | a Policy reconfere o tenant, sem confiar no binding | confiar só no binding, se um refactor garantir a cadeia em outro lugar; hoje a Policy é a segunda trava e custa uma comparação |
| T3 | negação contextual do `cancel_own`: 403 em vez de 404 | 403 (teste do T2) | o member já lê o assessment (`assessments.view`), então o 403 não revela nada; 404 esconderia um recurso que ele já vê | tratar 404 como regra única (leitura literal do item 19) se o Owner preferir esconder a regra de posse |
| T4 | filtro `environment` e `application` com id de outro tenant | lista vazia, `meta.total` 0 (`returns an empty list for an environment or application id of another tenant`) | a consulta parte da organização; filtro estrangeiro não casa com nada e não revela se o id existe | 404 para filtro estrangeiro revelaria a existência do id |
| T4 | 17 assessments, páginas 1 e 2; filtros combinados; filtro inválido | 15 + 2, mais novo primeiro (`lists newest first, 15 per page...`); `filters by status, environment and application`; 422 (`rejects an invalid filter with 422`) | mesmo envelope e tamanho dos demais `index` | `per_page` configurável, se uma tela precisar |
| T5 | versão de outra Application do mesmo tenant, de outro tenant, inexistente, ausente | 422 e nada gravado (`rejects invalid input with 422 and writes nothing`); a Action recusa mesmo sem o FormRequest (`rechecks that the version belongs to a specification of the application`) | a FK composta já barra no banco; o 422 evita o 500 e a Action revalida sob lock | deixar só a FK composta (um 500 no banco); nunca preferível, pois vaza erro de infraestrutura para o cliente |
| T5 | Project, Application, Environment e especificação arquivados | 409 e nada gravado (`answers 409 when the project, application, environment or specification is archived`) | invariante de ancestral arquivado (item 9) | 422 para a especificação arquivada, se o Owner ler T5 assim |
| T5 | corpo com `status`, `organization_id`, `environment_id`, `application_id`, `api_specification_id`, `created_by_membership_id`, escopo e motivo | ignorados: nasce `draft`, na rota, com o autor do token (`creates a draft for the caller, ignoring status...`) | mass assignment fora do `#[Fillable]`; os vínculos vêm da rota e do ator | rejeitar com 422 os campos proibidos em vez de ignorá-los, se o contrato quiser falhar alto; ignorar é o padrão do P2 e do P3 |
| T5 | janela de fim antes do início, de tamanho zero, data inválida | 422 | o CHECK do banco só dispara com os dois lados; o 422 evita o 500 | deixar o CHECK responder; viraria 500, nunca preferível |
| T6 | `PATCH` em `in_progress`, `completed`, `cancelled`; ancestral arquivado | 409 e sem auditoria (`answers 409 outside draft, in the action, and changes nothing`; `answers 409 when an ancestor is archived`) | regra na Action, sob lock, no padrão do lifecycle | congelar também no banco (ENG-FIND-043), com migration |
| T6 | `PATCH` com `status`, `environment_id`, `api_specification_version_id`, `organization_id` | ignorados; só título e janela mudam (`changes the title and the window of a draft...`) | ADR-0015, itens 2 e 7 | aceitar a troca de Environment ou de versão em `draft`, se o produto abrir o rascunho a recomeçar; o item 2 e a decisão D (confirmada) dizem que não |
| T6 | fim antes do início guardado, só com um dos lados | 422 (`rejects invalid input with 422`) | a comparação usa o valor já guardado | comparar só os campos enviados, se a janela deixar de ser validada contra o guardado; o banco aceitaria um fim antes do início e o CHECK viraria 500 |
| T7 | título de 151, de 150; motivo de 2001, 2000, vazio, só espaço e ausente | 422, 201 e 200, 422 (`rejects invalid input...`, `accepts a title of exactly 150...`, `rejects a blank, missing or oversized reason...`) | o título tem o `varchar(150)` do banco; o 2000 é do contrato | outro teto, por decisão do Owner |
| T8 | rascunho com o Environment editado depois; `in_progress` com cópia própria | rascunho mostra o atual; iniciado, a cópia; sem `scope_hash` (`shows the environment's current authorization in draft...`) | item 10 do ADR, confirmado | mostrar sempre a cópia do assessment, se o T06 passar a gravá-la no `draft`; hoje a cópia só nasce no `start` (decisão B) |
| T8 | assessment cancelado | traz o motivo (`shows the cancellation reason`) | decisão T8 | ocultar o motivo no `show`, se o Owner o tratar como dado sensível de leitura restrita; o T8 aprovou mostrá-lo |
| T9 | criar, atualizar e cancelar com texto reconhecível | a trilha traz só nomes de campos, sem título nem motivo (`changes the title and the window...`, `lets a member cancel what its membership created, auditing no reason`); `PATCH` sem mudança não audita (`does not audit a request that changes nothing`) | item 21 do ADR | gravar título e motivo na trilha, se a auditoria precisar do texto; o item 21 do ADR e o T9 proíbem por serem texto livre do cliente |
| T5 (rodada 2) | janela com offset: `-03:00` no `POST` e no `PATCH`; `until` `09:30-04:00` (13:30Z) com `from` 10:00Z guardado; `until` de mesmo instante; instantes invertidos com relógios de parede em ordem | grava e devolve o instante em UTC, 200, 422, 422 (`stores the same instant in UTC...`, `compares instants, not wall-clock times...`, `rejects a window whose instants are reversed...`); achado N1 do QE | um só instante (UTC) para validar, comparar e gravar, como no API_CONTRACT | recusar offset (mudança de contrato, não decidida) |
| T2, T3 (rodada 2) | Policy `create` com Application de um Project irmão, Project de outra organização e organização trocada | negado nos três (`refuses create when the project, the organization or the application chain...`); a mutação que removia o `project_id` sobrevivia (N2 do QE) | a Policy reconfere a cadeia, sem confiar no binding | nenhuma razoável: remover a trava deixaria a Policy depender do binding, e o teste N2 provou que a mutação passava |
| T9 (rodada 2) | o payload de `assessment_created` com título e escopo conhecidos | sem nenhum dos dois (assert no teste de criação) | o evento só carrega contexto, ação e sujeito | nenhuma razoável: gravar título ou escopo na trilha violaria o item 21 e o T9 |
| T2, T6 (QE) | qualquer papel com `update` edita rascunho de outro; página além da última | 200 e edição aceita; 200 com `data` vazio | item 18: `update` é de todos, sem `update_own` | uma permission `update_own`, por decisão do Owner |
| T2 (QE) | manager da org B cancela ou mostra assessment da org A pela URL da org A | 404 nos dois | `cancel_own` por id de membership é a regra aprovada (T2), e a org A não conhece a membership da B | se "criador" tiver de sobreviver à troca de membership, `cancel_own` por id de membership fica estreito demais |
| T3 (QE) | membership desativada, quem não é membro, administrador global sem membership | 404 | a membership ativa é a base da permission (ADR-0011); sem ela o `permission:` responde 404 antes de tudo | nenhuma razoável: 403 revelaria que o tenant existe |
| T3 (QE) | token só `read` em POST/PATCH, ou só `write` em GET; sem token; id que não é ULID em show, PATCH e cancel | 403 em cada, nada gravado; 401; 404 sem 500 | a ability do token só estreita o IAM do dono (ADR-0008); 401 sem token é a camada 1 | nenhuma razoável: aceitar um token sem a ability do método quebraria o limite de privilégio do token |
| T3 (QE) | o 403 só existe no cancel de um member que não criou; o `update` não tem negação contextual | como decidido | a regra é do `cancel_own` (T2); o `update` é de todos os papéis (item 18), sem negação contextual | `PATCH` limitado ao autor: permission `update_own` (questão de desenho, decisão do Owner) |
| T4 (QE) | `page=99`; `per_page=1000`; `page=abc` | 200 com `data` vazio e `current_page` 99; `per_page` ignorado; página volta a 1 | o `index` padrão do projeto devolve 200 vazio além da última página e fixa 15 por página; o cliente não escolhe o tamanho | clientes que queiram 404 além da última página, ou um `per_page` limitado, se uma tela precisar |
| T4 (QE) | `status=draft` com id de environment de outro tenant; filtro que não é ULID | lista vazia, total 0; 422 | a consulta parte da organização, então o id estrangeiro não casa e não revela existência; id que não é ULID é erro de formato (422) | 422/404 para id estrangeiro revelaria a existência do id |
| T6 (QE) | `PATCH` de corpo vazio em rascunho; após cancelar; cancelar duas vezes | 200 sem auditoria; 409; 409 | corpo vazio não muda nada, então não há o que auditar; estado final continua 409 pela Action | auditar a tentativa vazia, se uma investigação precisar de tentativas; hoje a trilha só registra mudança |
| T6 (QE) | só `until` antes do `from` guardado; só `from` depois do `until` guardado; `until` igual a `from`; título nulo ou em branco | 422 | a comparação usa o valor guardado, e o CHECK do banco só vale com os dois lados; o 422 evita o 500 | nenhuma razoável: aceitar um fim antes do início seria um 500 do CHECK |
| T6 (QE) | `until` nulo (limpar) | 200, limpo | limpar a janela é permitido em `draft`; ela só é exigida no `start`, que o T04 não expõe | exigir a janela já na criação, se o produto quiser rascunhos sempre iniciáveis; decisão C a deixou para o início |
| Resíduo (QE) | `PATCH` e `cancel` concorrentes | não executado (exige duas conexões); as duas Actions tomam o `AssessmentLock` `FOR UPDATE` depois dos `FOR SHARE`; desconhecido na execução | a `UpdateAssessment` e a `CancelAssessment` tomam o `AssessmentLock` `FOR UPDATE` depois dos `FOR SHARE`, então o desenho serializa; não foi executado (exige duas conexões) | um teste de concorrência real com duas conexões, se o JUDGE do T08 o exigir; se ele mostrar corrida, o desenho do lock muda |
| T2 (EA) | member cancela assessment já cancelado de outro member; o seu, já cancelado | 403 (a Policy vem antes do estado); 409 | a Policy decide o alcance antes do lifecycle, então o estado de um assessment alheio não vaza para quem não pode cancelá-lo | 409 antes de 403, se o produto quiser dizer ao member que o assessment alheio já está cancelado; vazaria estado de recurso fora do alcance |
| T2 (EA) | mutação `&&` trocada por `\|\|` na Policy `cancel` | morta pelo teste do 403 | prova que o teste do 403 pressiona a regra de posse | nenhuma razoável: é evidência da suíte, não uma opção |
| T4 (EA) | filtro em array (`status[]=`) ou com caixa errada (`DRAFT`) | 422 | o enum é estrito, como nos demais filtros | aceitar caixa mista, se um cliente exigir; amplia o contrato sem pedido |
| T4 (EA) | `show` e `PATCH` de um rascunho cujo Environment foi arquivado | 200 no `show`, 409 no `PATCH` | ler continua permitido sob ancestral arquivado (item 9) e escrever não | bloquear a leitura, se o Owner quiser esconder o histórico de ancestral arquivado; contraria a regra de leitura do P2 e do P3 |
| T5 (EA) | datas em ano 1 e em 9999 com offset | eram 500; agora 422 com erro no campo, e os limites internos aceitos (`answers 422 with an error on the field...`, `accepts the first and the last storable second`) | um 500 nunca é preferível; o intervalo é o do PostgreSQL e do cast (EM, rodada 4) | outro intervalo, se o Owner definir uma janela de negócio |
| T5 (EA) | `authorized_from` = "tomorrow" | 422 | "tomorrow" já dava 422 antes da `StorableInstant`: a regra `date` do Laravel roda `checkdate` sobre o `date_parse`, que não traz mês, dia e ano para texto relativo; a janela é data explícita | aceitar datas relativas, se a UI as enviar; o servidor não é o lugar de resolver "amanhã" |
| T7 (EA) | título de 150 emojis; de 151 "é" | 201; 422 | `max:150` conta caracteres, não bytes, igual ao `varchar(150)` do PostgreSQL | contar bytes, se a coluna mudar para bytes; não é o caso |
| T6 (EA) | mutação que removia o `AssessmentLock` do `UpdateAssessment` | morta | prova que os testes dependem do lock sobre os ancestrais | nenhuma razoável: é evidência da suíte |
| T8 (EA) | rascunho cancelado antes do início | `authorized_scope` `null` | a cópia do assessment nunca foi gravada, então `null` é honesto; mostrar o escopo do Environment faria um assessment cancelado parecer autorizado no escopo atual | mostrar o escopo do Environment até o fim, se o produto quiser; mudaria o item 10 |
| T8 (EA) | a listagem expõe o escopo do Environment a quem tem `assessments.view` | exposto | vale enquanto `environments.view` for de todos os papéis; o `show` do Environment mostra o mesmo texto | tirar `authorized_scope` da listagem, ou um resource enxuto, assim que `environments.view` deixar de ser universal |
| T5, T6 (QE) | offsets extremos; só a data; `@1735689600`; ano de cinco dígitos; vazio ou só espaço; fração de segundo | offsets extremos corretos; data = 00:00Z; `@timestamp` era aceito e agora 422; o ano de cinco dígitos deslocava em silêncio e agora 422; vazio limpa o campo; fração truncada ao segundo (`refuses lenient forms with 422...`, `accepts a date, a +14:00 offset and fractional seconds...`, `clears the window when the value is empty`) | um instante só, sem leitura ambígua do PHP, e a API ainda não foi publicada | aceitar `@timestamp` ou texto livre, se um cliente real exigir; o parser do PHP os lê de forma diferente do ISO e desloca o instante |
| T2 (SA) | um member edita a janela do rascunho de um colega (200) mas não o cancela (403); membro das orgs A e B é julgado pela membership da org da URL | como desenhado (item 18) | sim: a posse é da membership do tenant | `update_own`, se a edição tiver de ser só do autor, ou se a autoria tiver de sobreviver à recriação da membership |
| T3 (SA) | token só de escrita: cancelar o rascunho de um colega dá 403, um ULID aleatório dá 404 (sinal de existência) | não revela nada além de `assessments.view` | sim: quem cancela já lê | um papel com `cancel_own` sem `view`, ou a ability do token virar fronteira de confidencialidade: 404 também na negação contextual |
| T4 (SA) | filtro de environment estrangeiro; assessment estrangeiro pela URL da B; valores extremos de `page` | lista vazia; 404; 200 | sim: a consulta parte da organização | permissões por projeto ou environment: a Policy só por organização exporia demais |
| T8 (SA) | um manager edita ou arquiva o environment depois do rascunho de um member | o escopo novo é visível, o mesmo texto de `environments.view` | sim, enquanto `environments.view` for universal | `environments.view` deixar de ser universal, ou o hash do T06 virar o texto confirmado: proteger o campo ou mostrar só o hash |
| EM, ISO estrito e intervalo (SA) | um número JSON na janela | era 500 ou deslocamento; agora 422 (`refuses a JSON number, float or boolean...`) | sim: um só formato de entrada | aceitar épocas só por uma regra de inteiro explícita, se um cliente precisar |
| EM, 409 de especificação arquivada (SA) | versão de uma especificação arquivada de outra Application | 422 (o `exists` filtra primeiro pela Application), sem oráculo entre aplicações | sim: arquivada e estrangeira não se confundem para quem não alcança a outra aplicação | 422 para toda versão recusada, se arquivada e estrangeira tiverem de ser indistinguíveis |
| T10 | 20 mil linhas numa organização só | ver a medição abaixo | o índice atual abre com `organization_id` | um índice `(organization_id, created_at, id)`, se uma organização passar de alguns milhares |

Mutações do QE: 9 executadas. A M1 (Policy `create` sem o vínculo do Project) sobreviveu e agora é morta pelo teste N2; as outras foram mortas (filtro `application`, máximo de 2000, escopo exibido em rascunho, 409 da especificação arquivada, checagem da janela, member ganhando `cancel`, 409 do environment arquivado e máximo do título no update).

Também cobertos sem decisão própria: membership desativada e quem não é
membro recebem 404 no `POST`; o cancelamento de um assessment já final e o de
um com ancestral arquivado dão 409.

### T10 — plano da listagem

`EXPLAIN (ANALYZE)` em `napi_test`, com 20.001 assessments numa única
organização (o pior caso: todas as linhas casam), `ORDER BY created_at DESC,
id DESC LIMIT 15`:

| Consulta | Plano | Tempo |
|---|---|---|
| só a organização | Seq Scan, filtro `organization_id`, Sort top-N | cerca de 6 ms |
| organização e status | idem | cerca de 8 ms |
| organização e Environment | idem | cerca de 8 ms |
| `count(*)` da paginação | Seq Scan | cerca de 4 ms |

Com tabela pequena e uma organização dona de quase tudo, o planejador prefere
varrer; o `assessments_environment_index` (`organization_id`,
`application_id`, `environment_id`) abre com `organization_id` e serve ao filtro
por organização e por Environment quando há várias organizações. O custo
cresce de forma linear com os assessments de **uma** organização, não com a
tabela. Decisão (T10): nenhum índice novo no T04. Reavaliar com um índice
`(organization_id, created_at DESC, id DESC)` e um por `status` quando uma
organização passar de alguns milhares de assessments.

### Engineering Gate

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| `AssessmentController` e `AssessmentStatusController` | sim: cinco rotas | `EnvironmentController` e `EnvironmentStatusController` como padrão | — | não se aplica | criados; o `cancel` fica à parte, como o arquivamento |
| `AssessmentIndexRequest`, `StoreRequest`, `UpdateRequest`, `CancelRequest` | sim: limites `max:` explícitos e `authorize()` | o padrão do Environment | — | não se aplica | criados |
| `AssessmentResource` | sim: contrato público | `EnvironmentResource` | — | não se aplica | criado |
| `AssessmentPolicy` | sim: `cancel_own` e a cadeia do tenant | `EnvironmentPolicy` | — | não se aplica | criada e registrada no `AppServiceProvider` |
| `CreateAssessment`, `UpdateAssessment` | sim, um caso de uso cada (ADR-0007) | `CreateEnvironment` e `UpdateEnvironment` | transação e locks | não se aplica | criadas; o `UpdateAssessment` reusa o `AssessmentLock` |
| `CreateAssessmentDto`, `UpdateAssessmentDto` | sim: o padrão do domínio, a partir de `validated()` | `*EnvironmentDto` | — | não se aplica | criados |
| `AssessmentCreated`, `AssessmentUpdated` | sim (ADR-0005) | `AssessmentCancelled` | `Auditable` | não se aplica | criados |
| `AssessmentLifecycleException::notDraft()` | sim: o 409 do `PATCH` | a mesma exceção | — | não se aplica | método novo, sem regra de transição alterada |
| `Organization::assessments()` | sim: limita o `{assessment}` | `Organization::apiSpecifications()` | — | não se aplica | criada |
| Cinco cases em `OrganizationPermission` | sim (T1) | — | — | não se aplica | criados, sem `start` e `complete` |
| Índice por `status` ou por `created_at` | não: medido (T10) | — | — | não se aplica | não criado |
| Migration | não (decisão do Owner) | — | — | não se aplica | não criada |

Sem Abstraction Review: o T04 reaplica o padrão do Environment; nenhuma
interface, base class ou helper novo.

### Resíduos e pontos abertos

- **ENG-FIND-043, OPEN, para o JUDGE do P4-T08:** o banco não congela `title`
  depois do `start`; só a Action recusa o `PATCH` fora de `draft`. Um UPDATE
  por SQL direto muda o título de um assessment em andamento sem passar pelo
  trigger; o de um `completed` ou `cancelled` o trigger já recusa ("row is
  final"), então só `in_progress` fica exposto. Mitigação atual: nenhuma rota além do
  `PATCH`; o papel runtime é dono da tabela (ENG-FIND-039).
- Especificação arquivada no create: 409. Leitura do EM (rodada 2), não
  decisão do Owner: o texto aprovado de T5 diz "de uma especificação ativa da
  mesma Application; se não for, 422" e também "Exige Project, Application,
  Environment e especificação ativos; se não, 409"; o EM resolveu a favor do 409
  (ADR-0015, itens 5 e 9, e o precedente A3). O Owner é informado na entrega e
  pode mudar para 422 (uma condição em `CreateAssessment`).
- **N2 (SA), pré-existente (ENG-FIND-017):** os corpos de 404 diferem
  (`No query results…` do binding contra `Not found.` da permission).
- **N3 (SA), pré-existente:** um token só de escrita lê o assessment por um
  `PATCH {}` vazio; vale para todo `PATCH` sob ability por método HTTP.
- O `PATCH` não tem checagem contextual de dono: qualquer papel com
  `assessments.update` edita qualquer rascunho (item 18 dá `update` a todos os
  papéis, sem `update_own`); observação do QE, como decidido.
- Uma página além da última responde 200 com `data` vazio (QE), como nas
  demais listagens.
- `start` e `complete` seguem sem rota (§6.5); o `AssessmentEntrypointTest` não
  mudou.
- A listagem não pagina por cursor nem aceita `per_page`; o tamanho é fixo em 15.
- Concorrência de `PATCH` e `cancel` simultâneos: ambos tomam o assessment
  `FOR UPDATE` pelo `AssessmentLock`; verificado só por leitura do código,
  como o RK4 do T03.

## T05 — Testes de lifecycle e isolamento (2026-12-17)

Só testes: nenhuma linha de código de produto, migration, rota, `phpunit.xml`
ou `tests/Pest.php` mudou. Risco **R3**: os testes são a evidência de
fronteiras de lifecycle, autorização e tenancy, e um teste errado daria falsa
garantia. Escopo aprovado pelo Engineering Owner em 2026-12-17 (opção C1):
matriz de rastreabilidade, as lacunas G1 a G5, a conversão das sondagens que
faltavam (P1 a P7) e a correção do cabeçalho da verificação adversarial do T04.

Os testes foram escritos pelo primeiro piloto de WRITE real supervisionado
(AGENT-INFRA-03): um worker isolado, sem banco de dados no sandbox, que devolveu
só um patch. O Engineering Manager leu o patch inteiro e o aplicou sem
mudanças. Métricas e controles da capacidade ficam na
[EXECUTION_MATRIX](../../../.engineering/management/EXECUTION_MATRIX.md), não
aqui.

### Rastreabilidade

Arquivos: TT = `AssessmentTransitionTest.php`, API = `AssessmentApiTest.php`,
HG = `AssessmentHistoryGuardTest.php`, IN = `AssessmentIntegrityTest.php`,
EN = `AssessmentEntrypointTest.php`,
UT = `tests/Unit/Domain/Assessments/Enums/AssessmentStatusTest.php`, RC =
`tests/Feature/Security/RouteCoverageTest.php`.

| Item | Testes | Situação depois do T05 |
|---|---|---|
| A1 estados finais | UT; TT "refuses every transition..."; HG "never changes a final row" | coberto |
| A2 e U5/S2 motivo do `cancel` | TT (motivo vazio, ordem da checagem, motivo gravado como veio); API (422 e 2000) | coberto; NBSP segue UNKNOWN (ENG-FIND-038) |
| A3 ancestrais e responsável | TT "freezes every transition", "releases ... restored", responsável inativo | coberto |
| A4 trigger | HG | coberto |
| A5 Actions, 409, `status` | UT; TT 409; IN; API ignora `status` | coberto |
| A6 ordem de lock | TT ordem das transições; **G1** decisão por leitura feita dentro da Action, não pelo model recebido; **G2** ordem do `UpdateAssessment` | parcial: a ordem dos locks e a releitura dentro da Action estão cobertas; que essa releitura seja a travada vem da leitura do código (`AssessmentLock`, `$locked` em cada Action), não destes testes; espera real de lock **não** provada (RK4) |
| A7 auditoria na transação | TT (transições); **G3** create e update | coberto |
| U1 pontas da janela, U2 status da membership, U3 especificação como ancestral, U4 título editável, U5 tamanho máximo | TT e API (testes do T03 e do T04) | coberto |
| U6 | — | **UNKNOWN**: citado como "U1–U6" na decisão do T03, sem definição em nenhum documento versionado; não reconstruído |
| Opção A (cópia do escopo) | TT "copies the environment row it locked..." | coberto |
| T1 sem `start`, `complete`, `delete` | API; EN | coberto |
| T2 papéis e `cancel_own` | API; **G5** 403 antes de 409 | coberto |
| T3 tenant | API 404 entre organizações, não membro, administrador global, Policy sem binding; RC; **P1** abilities do token; **P2** 401; **P3** id que não é ULID | coberto |
| T4 listagem | API; **P4** bordas da paginação; **P5** `DRAFT` e `status[]` | coberto |
| T5 criação | API | coberto |
| T6 `PATCH` | API; **G2**; **G1e** e **G1f** | coberto |
| T7 limites | API; **P6** 150 emojis (201) e 151 "é" (422) | coberto |
| T8 leitura | API; **G4** cancelado antes do início mostra escopo `null`; **P7** `show` sob Environment arquivado | coberto |
| T9 auditoria da API | API; **G3** | coberto |
| T10 plano da listagem | medição (`EXPLAIN`), não teste | não se aplica |

### Testes adicionados

| Id | Arquivo, bloco | O que prova |
|---|---|---|
| G1a a G1f | TT, "Assessment decisions taken on the locked row" | com um model carregado antes da primeira chamada, a segunda decide por uma leitura feita dentro da Action, não pelo model recebido: start×start, cancel×cancel, complete→cancel, cancel→complete, `PATCH`→cancel (o cancel mantém o título novo, sem atualização perdida) e cancel→`PATCH` (recusado, 409 na API) |
| G2 | TT, "Assessment update locks" | `UpdateAssessment` trava projects, applications, api_specifications e environments em `FOR SHARE` e o assessment em `FOR UPDATE`, nessa ordem |
| G3 | API, "Assessment writes whose audit entry cannot be stored" | falha da auditoria desfaz a criação e a edição (ADR-0005) |
| G4 | API, "Showing assessments" | cancelado antes do início: escopo, referência e responsável `null` |
| G5 | API, "Cancelling assessments" | member cancelando assessment já cancelado de um colega recebe 403, não 409; nada muda |
| P1 a P3 | API, "Assessment API authentication and token abilities" | 403 por ability do token sem gravar nada; 401 sem token em todas as rotas; 404, nunca 500, para id que não é ULID |
| P4 a P7 | API, listagem, criação e leitura | `page=99`, `per_page=1000`, `page=abc`; `DRAFT` e `status[]` dão 422; título contado em caracteres; `show` sob Environment arquivado dá 200 |

**PATCH × cancel.** Os testes G1e e G1f seguem a derivação aprovada pelo Owner
a partir das regras existentes (T6 e A1), sem regra de negócio nova: as
operações se serializam; as duas ordens de chegada são válidas; não há
atualização perdida; um `PATCH` que chega depois do cancel recebe 409.

**O que o T05 não prova.** Os testes rodam em sequência, numa só conexão:
mostram o resultado de cada ordem de chegada e que a decisão vem de uma
leitura feita dentro da Action, não do model recebido; não mostram uma
intercalação concorrente nem que essa leitura seja a travada. Uma Action que
lesse o status com um SELECT sem lock, decidisse e só depois tomasse o
`AssessmentLock` passaria em todos os testes do T05: o G1 roda em sequência, e
os testes de ordem de lock só olham as consultas `FOR SHARE` e `FOR UPDATE`.
É a regressão que o Owner citou ao recusar o C2. A segunda barreira é o
trigger `napi_guard_assessment_history()` (HG), mas ela é parcial: recusa
escrever numa linha final ou refazer um início já gravado, então essas corridas
apareceriam como erro do banco; não cobre um `PATCH` só de título que chegue
depois de um início, porque o par `in_progress` → `in_progress` é permitido e
o título não está entre as colunas congeladas. Essa intercalação quebraria em
silêncio a regra "título editável só em rascunho". Hoje ela não é alcançável
por HTTP, porque ainda não há rota de início (T06/T07). Um teste de query log
numa só conexão, afirmando que nenhum SELECT simples em `assessments` vem
antes do `FOR UPDATE`, mataria essa mutação. Ficou fora do T05 porque está
fora do escopo C1 e a intercalação ainda não é alcançável; além disso,
exigiria nova sessão do worker. Deve entrar junto do T06/T07, quando a rota de início
existir, ou antes, se o `AssessmentLock` mudar ou se o JUDGE do T08 pedir
evidência além da leitura do código (achado SA-3 da Security Assurance). **RK4 continua aberto**, assim como o
resíduo de `PATCH` e `cancel` simultâneos do T04. A suíte com duas conexões
(`DatabaseTruncation`, `lock_timeout`, mudança em `phpunit.xml` e `Pest.php`)
foi recusada pelo Owner nesta task: aumenta infraestrutura sem provar a
regressão mais relevante (decidir por uma leitura sem lock antes de tomar o
lock). Se a Engineering Assurance ou o JUDGE do T08 lerem a ADR-0015 como
exigindo uma intercalação executada, isso volta como decisão própria.

### Validação

| Verificação | Resultado |
|---|---|
| Os dois arquivos, no host | 178 testes, 727 asserções, todos verdes na primeira execução |
| `composer test` | 1200 testes, 5767 asserções, verde |
| `composer lint` | verde |
| `composer analyse` | 0 erros |
| Mutações (QE) | 19 executadas, 18 mortas; ver abaixo |
| QE | PASS WITH NOTES; cada arquivo roda sozinho (104 e 74 testes) |

Mutações do QE, cada uma aplicada sozinha e desfeita depois (`app/` e
`routes/` limpos ao fim):

- **Mortas:**
  - estado lido do model recebido em vez da linha relida pela Action, em
    `start`, `complete`, `cancel` e `PATCH` (G1; o G1e sozinho não
    discrimina essa mutação, porque o Eloquent grava só as colunas alteradas);
  - `UpdateAssessment` sem o `AssessmentLock`, e `FOR UPDATE` trocado por
    `FOR SHARE` (G2);
  - evento de auditoria depois do commit, no create e no update (G3);
  - escopo do Environment exibido para cancelado ou para todo status (G4);
  - `authorize()` do cancel liberando assessment já cancelado (G5);
  - grupo de rotas sem `token.ability` (P1) e sem `auth:sanctum` (P2);
  - `per_page` vindo do cliente (P4);
  - `DRAFT` aceito (P5);
  - título medido em bytes, e limite trocado para 1000 (P6);
  - `show` com 409 sob Environment arquivado (P7).
- **Sobreviveu: binding por `where('id', ...)` simples.** É uma mutação
  equivalente: a coluna é texto, então um id que não é ULID também dá 404. O
  P3 fixa o contrato (404, nunca 500), não o mecanismo.
- **Notas do QE, sem bloqueio:**
  - o P4 não cobre `page=0`, `page=-1` nem `page[]`;
  - o caso `status[]=draft` não foi isolado por mutação própria;
  - o G2 lê a ordem de lock no texto SQL, o que é frágil se a gramática mudar;
  - o P7 prova só o rascunho; em andamento ou concluído, o `show` lê a cópia
    do próprio assessment;
  - o teste de 150 emojis e 151 "é" usa uma condicional para o valor esperado.

  O EM aceitou as notas como estão: nenhuma muda o que os testes provam nem
  os critérios de aceite do T05; cobri-las exigiria, além disso, uma nova
  sessão do worker, com re-import.

### Engineering Gate

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| Testes G1, G2, G3, G4, G5 e P1 a P7 | sim: lacunas reais da matriz | os padrões de cada arquivo (Actions diretas, query log, `AuditLog::creating`, `asToken`) | Pest e `RefreshDatabase` | não se aplica | criados nos dois arquivos existentes |
| Helper ou função global nova | não: os helpers do arquivo bastam | — | — | não se aplica | nenhum criado |
| Suíte de concorrência com duas conexões | não nesta task (C1) | — | `DatabaseTruncation`, segunda conexão, `lock_timeout` | não se aplica | não criada (decisão do Owner) |

Sem Abstraction Review: nenhuma interface, base class ou helper novo.

### Resíduos e pontos abertos

- **RK4** e o resíduo de concorrência do T04 seguem abertos (acima).
- **U6 = UNKNOWN.** Se aparecer evidência versionada ou uma decisão anterior,
  ela vai ao Owner antes de qualquer definição.
- A frase do cabeçalho da verificação adversarial do T04 foi corrigida; três
  linhas de SA continuam como sondagem (a correção as nomeia) e as linhas que
  já citavam um teste não foram reauditadas uma a uma. Converter essas linhas
  em testes só se o JUDGE do T08 usar a tabela do T04 como evidência de
  conformidade.
- Uma leitura sem lock antes do `AssessmentLock` passaria nos testes do T05
  (acima, "O que o T05 não prova"). O trigger é uma barreira só parcial: não
  cobre um `PATCH` só de título depois de um início. O teste de query log
  entra junto do T06/T07 (achado SA-3).
- SA-9: se o listener de auditoria passar a rodar em fila, o G3
  continuaria passando enquanto a auditoria deixaria de ser atômica.

### Fechamento (2026-12-21)

O Owner aprovou o fechamento do T05: PR #19 mergeado no `main` (merge commit
`0d3e7606761b6891cecba643f27af9caff1124ef`, 4 commits), com CI do PR e do
`main` verdes, `composer test` 1200/1200, lint e analyse verdes, e QE, EA e SA
em PASS WITH NOTES. Os resíduos acima continuam resíduos, não resolvidos:
RK4 aberto, U6 UNKNOWN, as sondagens SA T2, T3 e T4 (prioridade sugerida: T2), o SA-9,
a leitura sem lock e a cobertura parcial do trigger. O T05 não é prova formal
de toda concorrência relevante; a refutação consolidada fica para o JUDGE do
T08.

## T06 — Autorização e escopo (2026-12-21)

Risco **R3**: muda um contrato público (campo novo no `show`, aditivo), o
contrato interno do `start` (argumento obrigatório) e a auditoria do início.
Decisões do Engineering Owner de 2026-12-21 (registro no GOVERNANCE §13 a
cargo do EM):

- **D1:** o `start` continua interno. O T06 entrega o hash no `show`, calculado
  pelo servidor, o argumento obrigatório no `start`, o 409 sem gravação parcial
  e o hash no `assessment_started`. A rota `POST .../start` e a permissão
  `assessments.start` ficam para o T07. Nada no T06 precisou expor o `start`;
  o `AssessmentEntrypointTest` segue verde e inalterado.
- **D2:** SHA-256, sem normalização Unicode, sobre uma serialização canônica
  determinística, o **algoritmo de hash de confirmação** (abaixo). Mudar o
  algoritmo exige decisão explícita do Owner. Em 2026-12-22 o Owner decidiu
  que o algoritmo inclui a janela de execução (**v2**, GOVERNANCE §13); o v2
  substitui o v1, que foi superado antes de o T06 ser integrado: nenhum estado
  publicado do `main` o usou e nada foi gravado com ele.
- **D3:** sem coluna nem migration. O hash é recalculado da cópia congelada; o
  valor do início fica no `assessment_started`.
- **D4:** testes de query log do achado SA-3 entram no T06. São evidência
  nova, não prova formal de concorrência.

Decisões do EM dentro de D1 a D4 (informadas ao Owner na aprovação): as flags
exatas do `json_encode`, o codificador canônico público, o nome do campo
`authorized_scope_sha256` (ADR-0015, item 11), `null` para rascunho cancelado
antes do início, comparação byte a byte por `hash_equals()`, o 422 de escopo
vazio antes do 409 de confirmação, e `JsonException` como 500, nunca 409.

### Algoritmo de hash de confirmação v2

Implementado só em `App\Domain\Assessments\ScopeConfirmationHash`, usado pelos
três consumidores: o `show` (`AssessmentResource`), o `start` e o evento
`assessment_started`.

1. **Entrada:** a lista posicional `[authorized_scope,
   authorization_reference, responsible_membership_id, authorized_from,
   authorized_until]`, nessa ordem. Os três primeiros são string ou `null`,
   **como gravados**: sem `trim()`, sem trocar `''` por `null` (nem o
   contrário), sem cast, sem normalização Unicode ou de caixa, nada dependente
   de locale. Os dois últimos são um instante ou `null`: o instante vira o
   texto em UTC no formato `Y-m-d\TH:i:s.u\Z` (por exemplo
   `"2026-12-06T10:00:00.000000Z"`), convertido com `utc()` dentro da classe
   seja qual for o fuso de quem chama, com microssegundos preservados; uma
   ponta ausente continua `null`. Nenhum outro campo entra (o título não).
2. **Forma canônica:** recursivamente, um array que é lista
   (`array_is_list`) mantém a ordem; qualquer outro array é um mapa, ordenado
   por chave com `ksort(..., SORT_STRING)` e codificado como objeto JSON. As
   chaves são comparadas byte a byte em UTF-8 (ordem do `strcmp`, que é o que
   `SORT_STRING` faz), não por unidade de código UTF-16. A
   lista externa é lista, então suas posições nunca são reordenadas. No v2 a
   entrada não tem mapas; a regra faz parte do contrato para qualquer valor
   aninhado futuro. Valores fora de array, string, inteiro, booleano e `null`
   (float, objeto) são recusados, porque o v2 não define sua codificação.
3. **Serialização:** `json_encode()` do PHP com exatamente `JSON_THROW_ON_ERROR
   | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES |
   JSON_UNESCAPED_LINE_TERMINATORS`, nenhuma outra flag.
4. **Hash:** SHA-256 desses bytes UTF-8, em 64 dígitos hexadecimais
   minúsculos.

Comportamentos do PHP que o algoritmo assume (para quem reproduzir em outra
linguagem): sem espaço entre tokens; caracteres não ASCII, U+2028, U+2029 e
`/` saem crus; `"` e `\` saem como `\"` e `\\`; U+0008, U+0009, U+000A, U+000C
e U+000D saem como `\b`, `\t`, `\n`, `\f` e `\r`, e os demais controles abaixo
de U+0020 como `\u00XX` com hexadecimal minúsculo; DEL (U+007F) sai cru; array
vazio sai `[]` (mapa vazio e lista vazia não se distinguem); uma chave string
numérica como `"10"` vira inteiro e é ordenada como a string `"10"`. Texto que
não é UTF-8 válido lança `JsonException` em vez de ser trocado ou descartado,
para que dois valores diferentes nunca tenham o mesmo hash. Esse caso não é
alcançável hoje: o middleware `RejectInvalidUtf8` responde 400 e o PostgreSQL
recusa bytes inválidos.

Exemplo: `["api.staging.example.test, read-only accounts",null,"01JABCDEFGHJKMNPQRSTVWXYZ0","2026-12-06T10:00:00.000000Z","2026-12-06T18:00:00.000000Z"]`
→ `f16b81134890b1f1abc3798cc64351eb61f208b3f45ecde835a75e0b5cf2616a`.

**Algoritmo v2 (decisão do Engineering Owner de 2026-12-22, GOVERNANCE §13).**
Entradas: escopo, referência, responsável e a janela, nessa ordem. Formato dos
instantes: UTC, `Y-m-d\TH:i:s.u\Z`, ou `null`. Fontes: o `show` em `draft`
lê escopo, referência e responsável do Environment e a janela do próprio
assessment; depois do início, tudo vem da cópia congelada. O `start` lê a
janela da linha do assessment travada `FOR UPDATE` (a mesma trava do
`UpdateAssessment`), então uma edição da janela não pode ser gravada (commit) entre a
comparação e a cópia; o evento usa a cópia congelada. A recusa 4 (janela
ausente ou fora dela) continua antes da 8 (confirmação), que segue a última.
No `meta` do `assessment_started`, `authorized_from` e `authorized_until` saem
como `toIso8601String()` (`+00:00`, sem microssegundos), enquanto o hash codifica
`Y-m-d\TH:i:s.u\Z`: quem recalcular o hash a partir do `meta` tem de
recodificar a janela. O formato do `meta` não mudou (seria mudança de contrato
da auditoria, fora da decisão). O `show` e a listagem não trazem marcador de
algoritmo (teste da API).
O nome `authorized_scope_sha256` não muda, e não há marcador de algoritmo na
resposta nem na auditoria: uma entrada sem marcador é v2; um v3 futuro tem de
acrescentar o marcador e exige decisão do Owner. O v2 foi decidido antes de o
T06 ser integrado e não tem valor gravado de v1 (D3).

Origem: as recomendações do Engineering Manager de 2026-12-22, aceitas pelo
Owner no mesmo dia (GOVERNANCE §13, linha de 2026-12-22). O item 2, na íntegra:

> 2. **EA-1 (P4-T06):** a janela (`authorized_from` e `authorized_until`) não entra na confirmação v1. Hoje um membro pode estender a janela pouco antes do start, e o manager confirma sem ter visto. As opções são:
>    - (a) aceitar e documentar;
>    - (b) um algoritmo v2 que inclua a janela, antes ou dentro do T07.
>
>    Recomendo (b), porque é o mesmo motivo que o ADR-0015 dá para o hash existir.

### Contrato

- **`show`:** `authorized_scope_sha256` é o hash de exatamente o que a
  resposta mostra: em `draft`, dos valores atuais do Environment e da janela do
  assessment; em `in_progress`, `completed` e `cancelled` depois do início, da cópia
  congelada; `null` quando não há cópia (rascunho cancelado antes do início),
  nunca o hash de `null`s.
- **`start` (interno):** recebe o hash esperado como argumento obrigatório.
  Recusas, na ordem em que são verificadas; nenhuma grava nada nem dispara
  evento:
  1. e 2., de cima para baixo enquanto cada lock é tomado
     (`AssessmentLock`): assessment ou ancestral de outra organização → não
     encontrado (404); Project, Application, especificação ou Environment
     arquivado → a exceção de lifecycle do ancestral (409);
  3. estado que não pode iniciar → 409;
  4. sem janela inteira, ou fora dela → 409;
  5. responsável do Environment sem membership ativa → 409;
  6. escopo do Environment vazio depois do `trim()` → 422;
  7. ator sem membership na organização → não encontrado;
  8. hash recebido diferente do hash da linha do Environment travada em
     `FOR SHARE` e da janela da linha do assessment travada `FOR UPDATE`, comparado byte a byte com `hash_equals()` (maiúsculas ou
     espaços são divergência) → 409 `{message}`, sem o hash nem o escopo na
     mensagem; a exceção guarda o assessment sem relações, portanto sem o
     escopo do Environment.

  A comparação é a última verificação, imediatamente antes da cópia. O
  formato do hash (`^[0-9a-f]{64}$`) é validação do request do `start`
  público (T07); aqui qualquer outra string é só divergência.
- **Auditoria:** `assessment_started` ganha `authorized_scope_sha256`,
  calculado da cópia recém-congelada; nunca o texto do escopo.

### Premissas da D3 e como estão cobertas

| Premissa | Evidência no código | Testes |
|---|---|---|
| Os campos congelados não mudam depois do início | CHECK `assessments_start_check` (cópia toda ou nada; obrigatória em `in_progress` e `completed`); trigger `napi_guard_assessment_history()` congela escopo, referência, responsável **e a janela** (`authorized_from`, `authorized_until`) fora de `draft` e recusa qualquer UPDATE de linha final | HG (T03; linhas `authorized_from` e `authorized_until` do dataset de `AssessmentHistoryGuardTest`); API "keeps the confirmation of a started assessment when its environment changes". Se uma tarefa futura permitir estender a janela em andamento, o trigger relaxa e o hash de todo assessment iniciado deixa de ser reproduzível: exige decisão do Owner |
| O algoritmo v2 é estável | uma única classe, usada pelos três consumidores | Unit `ScopeConfirmationHashTest` (strings canônicas e hashes literais calculados fora da classe); TT meta literal; API ida e volta |
| O fuso é UTC | `timestamp(0)` sem fuso nas colunas da janela e `'timezone' => 'UTC'` fixo em `config/app.php` (linha 68): os instantes lidos são UTC, e o hash os formata com `utc()` | rege o hash **e** a recusa 4 (janela e "agora" comparados em UTC). Mudar o fuso da aplicação moveria todos os hashes recalculados e a janela efetiva; sem teste que fixe o fuso, a linha de configuração é código revisado | Unit (instantes explícitos em UTC, também sob outro `date.timezone`) |
| Editar o Environment não muda o hash do assessment | o `show` depois do início lê a cópia; a cópia é literal (escopo e referência byte a byte; o responsável é o mesmo ULID lido por `whereKey`) | API: os três campos do Environment mudam, o hash do iniciado não muda, um rascunho novo no mesmo Environment mostra outro hash |

Nenhuma premissa se mostrou falsa no código.

### Testes adicionados ou alterados

Arquivos: Unit = `tests/Unit/Domain/Assessments/ScopeConfirmationHashTest.php`,
TT e API como no T05.

| Teste | O que prova |
|---|---|
| Unit, vetores v2 (substituem os v1), hashes literais, um campo muda, a janela (cada ponta, `null`, mesmo instante em outro offset, microssegundos), ano civil ≠ ano ISO (2027-01-01, 2024-12-30) e os extremos 0001 e 9999, posições, `null` ≠ `''`, sem normalização (NFC/NFD, espaço, caixa), UTF-8 inválido, mapas ordenados e listas na ordem, tipos recusados | o algoritmo v2, sem banco |
| TT "starts a draft with a copy..." (alterado) | `meta` exato com o hash literal da cópia; nenhum texto do escopo ou da referência na linha de auditoria |
| TT "refuses a confirmation that does not match..." (vazio, um dígito, maiúsculas, com espaços, de outra autorização) | 409 `{message}` exato, sem hash nem escopo; nada gravado; nenhuma auditoria; nenhum `AssessmentStarted` (espião `Event::listen`, sem `Event::fake`, que calaria a auditoria) |
| TT "compares against the environment row it locked..." | a comparação usa a linha travada, não o model já carregado |
| TT "answers not found, not a stale confirmation..." | outro tenant e ator sem membership dão não encontrado antes de qualquer 409 |
| TT "reports the earlier refusal..." | as recusas 3 a 6 vencem um hash vencido, inclusive o 422 de escopo vazio |
| TT "Assessment statement order" (SA-1, SA-2, SA-3) | em `start`, `complete`, `cancel` e `update`, nenhum SELECT simples em `assessments` antes do `FOR UPDATE` e nenhuma escrita antes dele; no `start` bem-sucedido, só `update assessments` e `insert audit_logs`, depois de todos os locks; no hash divergente, os seis locks na ordem e nenhuma escrita |
| API "shows the environment's current authorization..." (alterado; v2: inclui a janela) e "shows no authorization... cancelled before the start" (asserção acrescentada) | o hash literal em `draft` e depois do início; `null` sem cópia |
| API "shows exactly the documented keys, with no algorithm marker..." (v2) | o `show` e a listagem têm exatamente as 22 chaves documentadas, em `draft` e depois do início: nenhum marcador de algoritmo |
| API "Assessment scope confirmation through the show" (v2: o hash inclui a janela) | hash da cópia em `in_progress`, `completed` e cancelado depois do início; ida e volta `show` → `start` → auditoria → `show`; editar o Environment depois do início não muda o hash; editar escopo, referência ou responsável pelo `PATCH` antes do início torna o hash antigo um 409 sem gravação, e o novo inicia |
| TT "refuses a confirmation read before the window was edited" e API "refuses the hash read before the window was widened..." (v2) | EA-1: hash lido, janela editada pelo `UpdateAssessment`, `start` com o hash antigo → 409, nada gravado, sem evento nem auditoria; o hash novo inicia. O "sem evento" é provado só no TT, pelo espião `Event::listen`; a API prova a ausência de linha de auditoria |
| API "changes the show hash when only the window is edited in draft" (v2) | editar só `authorized_from` ou só `authorized_until` muda o hash do `show` e da listagem |
| TT "refuses a confirmation that does not match..." (alterado no v2) | a mensagem do 409 agora nomeia os itens confirmados (escopo, referência, responsável e janela) e manda reler o assessment, sem valor nem hash; o caso "of another authorization" é um literal v2 de cinco elementos |
| TT "compares against the environment row it locked..." (alterado no v2) | o hash em memória inclui a janela |
| TT "records the hash of the assessment's frozen copy, never of its environment" (v2: inclui a janela e não é o hash sem janela) (correção pós-revisão, QE-1) | o `meta` do `assessment_started` vem da cópia congelada, não do Environment, mesmo que o Environment mude depois (D3: a auditoria guarda o valor do início) |
| API "lists the confirmation hash on every row..." (correção pós-revisão, QE-3) | o campo também aparece na listagem: em `draft`, o hash dos valores atuais do Environment; depois do início, o hash da cópia |

Os testes de query log provam a ordem e o modo de lock das consultas numa só
conexão e que a decisão e as escritas vêm depois delas. Leem o texto SQL e são
frágeis a mudança de gramática (o mesmo risco aceito no G2). **Evidência nova
≠ prova formal de concorrência; RK4 segue OPEN**: nada aqui intercala duas
transações, mostra que um `UpdateEnvironment` concorrente espera o
`FOR SHARE`, nem cobre caminhos que contornam a Action (RK2). RK4 só muda
pelo JUDGE do T08.

### Engineering Gate

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| `ScopeConfirmationHash` | sim: três consumidores (`show`, `start`, auditoria) precisam do mesmo valor; divergência quebra o contrato | não | `json_encode`, `hash()` e `hash_equals()` do PHP fazem o trabalho; a classe só fixa entrada, ordem e flags | não se aplica | criada, estática e sem estado, ao lado do `AssessmentLock` |
| Fábrica `scopeConfirmationMismatch` | sim | a classe `AssessmentLifecycleException` (409, `dontReport`) | — | não se aplica | fábrica nova na classe existente |
| Coluna para o hash, migration | não (D3) | — | recalcular da cópia congelada | não se aplica | não criada |
| Rota, Policy, permissão `assessments.start` | não (D1) | — | — | não se aplica | não criadas (T07) |
| Validação do formato do hash | não no T06 | — | regra de FormRequest no T07 | não se aplica | não criada |
| Pacote de JSON canônico (RFC 8785) | não | — | `json_encode` com flags fixas | não se aplica | não adotado |

Sem Abstraction Review: nenhuma interface, base class ou helper compartilhado.

### Notas para o P4-T07

- **EA-1:** a janela (`authorized_from`, `authorized_until`) não faz parte da
  confirmação no v1. Há decisão pendente com o Owner antes do T07: aceitar
  assim, ou adotar um v2 que inclua a janela. **Resolvido pelo v2** (decisão do
  Owner de 2026-12-22, GOVERNANCE §13): a janela entra no hash, entregue no T06
  antes do merge.
- **EA-5:** 422 para o formato da confirmação `^[0-9a-f]{64}$` no FormRequest,
  e o corpo do 409 documentado em `docs/api/v1.md` quando a rota entrar.
- **SA-2:** o hash confirma conteúdo; não é capability nem nonce. A rota exige
  permission e Policy próprias, e nenhum documento pode descrevê-lo como token
  de autorização.
- **SA-4:** o início público mantém `permission:assessments.start`, que exige
  membership ativa; `sole()` aceita qualquer status de membership.
- **SA2-3:** o `classification` do Environment não é confirmado nem
  congelado no início. Regra: todo campo que ganhar significado de autorização
  entra na confirmação (v3, com marcador e decisão do Owner) ou é congelado
  no `start`.
- **SA2-5:** os testes de organização estrangeira da rota de início têm de
  afirmar o corpo da resposta, e não só o 404.
- **EA-4:** as demais recusas do `start` ainda carregam as relações na
  exceção; aplicar `withoutRelations()` a todas as factories é tarefa
  posterior.

### Resíduos e pontos abertos

- **RK4** segue aberto (acima); a intercalação `PATCH` de título depois de um
  início continua inalcançável por HTTP até o T07.
- O ADR-0015, item 11, foi editado neste T06 para listar a janela entre os
  valores confirmados, por decisão do Owner de 2026-12-22 (algoritmo v2); o
  status do ADR não mudou. Se o ADR deve apontar para o algoritmo v2 na
  aceitação segue como questão do Owner.
- O algoritmo depende de comportamentos específicos do `json_encode` do PHP
  (acima). Um cliente que recalcule o hash em outra linguagem tem de
  reproduzi-los; hoje o cliente só devolve o valor do `show`.
- Recomputar fora do PHP exige escrever o instante com seis dígitos de fração e
  `Z` (`2026-12-06T10:00:00.000000Z`). O `toISOString()` do JavaScript escreve
  só milissegundos (`.000Z`), e o `isoformat()` do Python omite `.ffffff`
  quando é zero e escreve `+00:00`: em ambos o hash diverge de todo
  `start`. Tratar um verificador fora do PHP é um v3 e decisão do Owner.

### Fechamento (2026-12-22)

O Owner aprovou o T06 para PR em 2026-12-22 e fez o merge do PR #22 no mesmo
dia (merge commit `7d5fee60b4371446365e604c98e1348665e54ab1`). Os dois
commits ficaram separados por decisão do Owner, para preservar a evolução no
histórico: `7d29f17` (algoritmo v1) e `3075ebf` (algoritmo v2, com a janela,
substituindo o v1 antes do merge). O campo continua `authorized_scope_sha256`.
O CI do PR e o do `main` passaram, e o `composer test` deu 1281/1281, com lint
e analyse verdes. QE, EA e SA terminaram em PASS WITH NOTES nas duas versões.

Os resíduos acima continuam resíduos, não resolvidos: RK4 aberto até o JUDGE
do T08, as notas para o P4-T07 e a questão do ADR-0015 apontar para o v2 na
aceitação. As unidades do T06 estão no histórico de execução (EXEC-030,
EXEC-033, EXEC-034 e EXEC-039 a EXEC-047) e no relatório
[`.engineering/reports/2026-12-22-p4-t06-authorization-scope.md`](../../../.engineering/reports/2026-12-22-p4-t06-authorization-scope.md).
