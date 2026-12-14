# P4 — Assessments

[← Produto](../README.md) · [Roadmap](../roadmap.md) · [ADR-0015](../../architecture/decisions/ADR-0015-assessment-lifecycle-and-scope.md) · [ADR-0012](../../architecture/decisions/ADR-0012-project-tree-tenant-integrity.md) · [P3](p3-api-inventory-openapi.md)

**Status:** em andamento · **JUDGE:** pendente (T08)

## Escopo

| Task | Entrega | Situação |
|---|---|---|
| T01 | ADR-0015 com lifecycle, escopo autorizado, checklist e permissões; seis decisões confirmadas pelo usuário em 2026-12-02 | concluída |
| T02 | tabela `assessments` (FKs compostas, CHECKs, triggers), model, enum e factory | concluída (2026-12-02) |
| T03 | transições por Actions e `napi_guard_assessment_history()` | implementada (2026-12-13), em revisão |
| T04 | permissões `assessments.*`, Policy e API | — |
| T05 | testes de lifecycle e isolamento | — |
| T06 | autorização e escopo: cópia e confirmação por hash | — |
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
- **U4:** o título continua editável depois do `draft` no banco; o T04 decide.
