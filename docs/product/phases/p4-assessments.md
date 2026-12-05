# P4 — Assessments

[← Produto](../README.md) · [Roadmap](../roadmap.md) · [ADR-0015](../../architecture/decisions/ADR-0015-assessment-lifecycle-and-scope.md) · [ADR-0012](../../architecture/decisions/ADR-0012-project-tree-tenant-integrity.md) · [P3](p3-api-inventory-openapi.md)

**Status:** em andamento · **JUDGE:** pendente (T08)

## Escopo

| Task | Entrega | Situação |
|---|---|---|
| T01 | ADR-0015 com lifecycle, escopo autorizado, checklist e permissões; seis decisões confirmadas pelo usuário em 2026-12-02 | concluída |
| T02 | tabela `assessments` (FKs compostas, CHECKs, triggers), model, enum e factory | concluída (2026-12-02) |
| T03 | transições por Actions e `napi_guard_assessment_history()` | próxima |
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
