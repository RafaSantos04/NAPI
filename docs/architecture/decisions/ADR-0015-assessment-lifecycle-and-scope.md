# ADR-0015 — Assessment: lifecycle, escopo autorizado e integridade com a versão da especificação

[← ADRs](README.md) · [Roadmap](../../product/roadmap.md) · [ADR-0012](ADR-0012-project-tree-tenant-integrity.md) · [ADR-0014](ADR-0014-api-specification-versioning.md)

## Status

Proposed (P4-T01, 2026-12-02), com as
[seis decisões](#decisões-confirmadas) confirmadas pelo usuário na mesma data.
A implementação segue este texto a partir do T02; o JUDGE do T08 o confere item
a item antes de ele passar a Accepted, como no P3.

Já decidido com o usuário:

- o banco garante que Environment e versão são da mesma Application;
- o assessment guarda uma cópia do `authorized_scope`;
- os estados são `draft → in_progress → completed`, mais `cancelled`, só por
  Actions;
- as permissões são `assessments.*`, e o ADR diz quem conclui e quem cancela.

## Context

O P4 registra avaliações manuais de uma aplicação real. O roadmap pede
checklist e máquina de estados; versão, environment, iniciador e datas
explícitos; autorização e escopo registrados **antes** de qualquer teste real.
O gate é um piloto concluir um assessment sem runner automatizado.

Três problemas concretos:

1. **Compatibilidade.** A versão pertence a uma especificação da Application
   (ADR-0014) e o Environment também. Nada hoje impede ligar o staging de uma
   aplicação ao contrato de outra do mesmo tenant.
2. **Escopo mutável.** `environments.authorized_scope` é editável por quem tem
   `environments.update`, inclusive o member. Se o assessment só apontasse para
   ele, editar o ambiente reescreveria o que foi autorizado no passado.
3. **Pendências de outras fases.** O P2 deixou em aberto se o assessment exige
   responsável ativo; o [modelo de segurança](../../product/security-product-model.md)
   exige organização, responsável, escopo, ambiente e **janela de execução**
   registrados antes de testar alvos reais.

O NAPI não envia tráfego ao alvo no P4. Automação, egress e SSRF são do P10.

## Decision

### Modelo

1. **`Assessment`** (tabela `assessments`, código em `app/Domain/Assessments`)
   é uma avaliação manual de **um** Environment contra **uma** versão da
   especificação. É o `SecurityAssessment` do modelo de produto. O nome sem o
   prefixo, fora de `app/Domain/Security`, evita confusão com o Security Lab:
   `SecurityTestRun` não é reutilizado nem generalizado.
2. **Colunas:**

   | Grupo | Colunas |
   |---|---|
   | Vínculos, imutáveis | `organization_id`, `application_id`, `environment_id`, `api_specification_id`, `api_specification_version_id`, `created_by_membership_id` |
   | Editáveis em `draft` | `title`, `authorized_from`, `authorized_until` |
   | Cópia do escopo, gravada no início | `authorized_scope`, `authorization_reference`, `responsible_membership_id` |
   | Início | `started_by_membership_id`, `started_at` |
   | Fim (conclusão ou cancelamento) | `finished_by_membership_id`, `finished_at`, `cancellation_reason` |
   | Estado | `status`, `created_at`, `updated_at` |

3. **Integridade por FK composta, sem coluna nova no P3.** Todas `NOT NULL` e
   `restrict` (ADR-0012, item 3):
   - `(organization_id, application_id, environment_id)` →
     `environments(organization_id, application_id, id)`;
   - `(organization_id, application_id, api_specification_id)` →
     `api_specifications(organization_id, application_id, id)`;
   - `(api_specification_id, api_specification_version_id)` →
     `api_specification_versions(api_specification_id, id)`;
   - as memberships, por `(organization_id, <coluna>)`. As do escopo, do início
     e do fim só existem depois do `draft`; a coluna `organization_id` é
     sempre `NOT NULL`, e o CHECK do item 6 diz quando cada uma é obrigatória.

   Os três alvos ganham um `UNIQUE`. A `application_id` de Environment e de
   especificação já é imutável por trigger, e a versão é append-only, portanto
   a compatibilidade não se desfaz depois do INSERT.

   **Comprovado em protótipo com rollback:** aceita Environment e versão da
   mesma Application; recusa (`23503`) Environment de outra Application,
   especificação de outra Application, versão de outra especificação, linha de
   outro tenant e `organization_id` trocado.
4. Sem `archived_at`, SoftDeletes ou DELETE. Um trigger `BEFORE DELETE`
   reutiliza `napi_prevent_row_mutation()`. `cancelled` é o fim de um assessment
   que não deve seguir.

### Lifecycle

5. **Estados e transições:**

   ```text
   draft ──start──▶ in_progress ──complete──▶ completed
     │                   │
     └──────cancel───────┴──────────────────▶ cancelled
   ```

   | Transição | Exige |
   |---|---|
   | `create` → `draft` | Project, Application, Environment e especificação ativos |
   | `start` | o mesmo, mais responsável do Environment com membership ativa e agora dentro da janela autorizada; grava a cópia do escopo, quem iniciou e quando, e cria o checklist |
   | `complete` | nenhum item do checklist pendente |
   | `cancel` | `cancellation_reason` |

   `completed` e `cancelled` são finais. Não há reabertura: um erro vira um
   assessment novo, e o histórico fica.
6. **O banco recusa o que não pode existir:**
   - CHECK de `status` e de coerência: em `draft`, as colunas de escopo e de
     início são nulas; em `in_progress` e `completed`, obrigatórias, com a
     janela; em `cancelled`, todas nulas ou todas preenchidas. `authorization_reference`
     é opcional, como no Environment, mas só existe com o início. As de fim
     só existem em `completed` e `cancelled`; `cancellation_reason`, só em
     `cancelled`; `authorized_until > authorized_from`;
   - trigger `napi_prevent_tenant_reassignment()` (existente) nos vínculos do
     item 2;
   - trigger novo, `napi_guard_assessment_history()`: linha final não muda;
     fora de `draft`, a cópia do escopo, a janela e o início não mudam; o estado
     não volta para `draft`.

   As regras que dependem de outras linhas (checklist, ancestrais, responsável)
   ficam nas Actions, sob lock.
7. **`status` não é fillable** e não existe no `PATCH`. Cada transição é uma
   Action (`StartAssessment`, `CompleteAssessment`, `CancelAssessment`), com
   `AssessmentLifecycleException` (409) para transição inválida, no padrão do
   P2 e do P3. Um `match` no enum `AssessmentStatus` basta; não entra
   biblioteca de máquina de estados.
8. **Locks, na ordem do ADR-0012:** Project, Application, especificação e
   Environment em `FOR SHARE`, e o assessment em `FOR UPDATE`. Assim, iniciar
   serializa com editar ou arquivar o Environment: a cópia é a do escopo
   vigente, e duas chamadas simultâneas de `start` dão um 200 e um 409.
9. **Ancestral arquivado** congela o assessment (409), inclusive concluir e
   cancelar, como no resto da árvore. Restaurar o ancestral o libera.

### Escopo autorizado

10. **A cópia é gravada no `start`, e não na criação.** Em `draft`, a API mostra
    o escopo vigente do Environment; ao iniciar, quem tem `assessments.start`
    confirma o que está lá. Depois disso, editar o Environment não altera o
    assessment.
11. **O `start` confirma o texto que a pessoa leu.** O payload traz
    `authorized_scope_sha256`, devolvido pelo `show` e calculado sobre o escopo,
    a referência, o responsável e a janela de execução (`authorized_from` e
    `authorized_until`, em UTC); se algum mudou desde então, a resposta é 409 e
    nada é gravado. Sem isso, um member que edita o Environment ou a janela um
    segundo antes mudaria o que o manager aprovou. A janela entra por decisão do
    Engineering Owner de 2026-12-22 (algoritmo v2, GOVERNANCE §13).
12. **Janela de execução** (`authorized_from`, `authorized_until`) é obrigatória
    para iniciar. O `start` fora dela é 409. Registrar resultados e concluir
    depois de `authorized_until` é permitido: o NAPI não gera tráfego, e o
    relato costuma vir depois do teste.

### Checklist

13. **Catálogo em código, copiado no `start`.** Uma lista pequena e versionada,
    com chave interna estável (por exemplo, `object_level_authorization`),
    título e referência externa opcional (`API1:2023`), inspirada no OWASP API
    Security Top 10 2023. A chave interna não depende da lista externa
    (modelo de segurança, "Relação com categorias").
14. **`assessment_checklist_items`**: FK composta para o assessment, `key`
    (única por assessment), `title`, `reference`, `catalog_version`, `position`,
    `result`, `notes`, `reviewed_by_membership_id` e `reviewed_at`. A cópia
    impede que mudar o catálogo reescreva um assessment antigo.
15. **Resultados:** `pending`, `no_issue`, `issue_found`, `not_applicable` e
    `not_tested`. Os dois últimos exigem `notes`. `not_tested` existe porque
    erro técnico ou falta de acesso **nunca** é "sem problema".
16. `notes` tem até 2.000 caracteres e não é lugar de evidência nem de segredo;
    evidência privada é do P5. O texto não vai para a auditoria.
17. Itens só mudam em `in_progress`. A escrita trava o assessment em
    `FOR SHARE` e o item em `FOR UPDATE`; `complete` trava o assessment em
    `FOR UPDATE`, e por isso espera as escritas em andamento.

### Autorização

18. **Sete permissões contextuais**, na arquitetura do ADR-0008:

    | Permission | owner | manager | member |
    |---|---|---|---|
    | `assessments.view` | sim | sim | sim |
    | `assessments.create` | sim | sim | sim |
    | `assessments.update` (título, janela em `draft`, checklist) | sim | sim | sim |
    | `assessments.start` | sim | sim | não |
    | `assessments.complete` | sim | sim | não |
    | `assessments.cancel` (qualquer um) / `assessments.cancel_own` | sim | sim | só `cancel_own` |

    - **`start` fora do member:** iniciar afirma que o teste está autorizado, e o
      member pode editar o escopo do Environment. Quem edita o escopo não
      confirma sozinho.
    - **`complete` fora do member:** quem registra os resultados não os fecha
      sozinho. O owner pode fazer tudo, o que atende a organizações de uma
      pessoa.
    - **`cancel_own`** vale para o assessment que a própria membership criou;
      a regra fica na Policy, como em `archive_own`.
19. Papel nunca é testado em controller, middleware ou Policy. Tenant
    estrangeiro e falta de permissão respondem 404; estado inválido, 409.

### API

20. **Rotas rasas**, como no ADR-0014 (`/api/v1/organizations/{organization}`):

    | Método e caminho | Permission |
    |---|---|
    | `POST` `.../projects/{project}/applications/{application}/environments/{environment}/assessments` | `create` |
    | `GET` `/assessments` (filtros: `status`, `environment`, `application`; paginada) | `view` |
    | `GET`, `PATCH` `/assessments/{assessment}` | `view`, `update` |
    | `POST` `/assessments/{assessment}/start`, `/complete`, `/cancel` | `start`, `complete`, `cancel_own` |
    | `GET` `/assessments/{assessment}/checklist-items` | `view` |
    | `PATCH` `/assessments/{assessment}/checklist-items/{checklistItem}` | `update` |

    A listagem é uma só, por organização: a fila de trabalho atravessa
    ambientes, e os filtros cobrem o resto. Um filtro com id de outro tenant
    devolve lista vazia. Todas herdam `throttle:authenticated` e o corpo de
    64 KB; nenhuma é operação cara.

### Auditoria

21. Eventos na transação da Action: `assessment_created`, `_updated`,
    `_started`, `_completed`, `_cancelled` e
    `assessment_checklist_item_reviewed` (chave, resultado anterior e novo).
    O `_started` registra ambiente, versão, janela e o SHA-256 do escopo, e não
    o texto. `cancellation_reason` e `notes` também não entram na trilha.

## Decisões confirmadas

O usuário aprovou as seis recomendações em 2026-12-02.

| # | Pergunta | Decisão | Alternativa descartada |
|---|---|---|---|
| A | Quem inicia e conclui? | owner e manager (item 18) | member também; mais ágil em equipe pequena, mas quem edita o escopo o confirma |
| B | Quando copiar o escopo? | no `start`, com confirmação por hash (itens 10 e 11) | na criação; um rascunho antigo iniciaria com escopo vencido |
| C | Janela de execução obrigatória? | sim, para iniciar (item 12) | opcional no piloto |
| D | Environment e versão mudam em `draft`? | não; cancela e cria outro (item 2) | permitir trocar a versão em `draft` |
| E | Coluna de tipo (`manual/automated/hybrid`, card P4-T02)? | não agora: só existe `manual`, e acrescentar a coluna com default no P10 é barato | criar já, com um único valor possível |
| F | Itens próprios do cliente no checklist? | não no P4; o catálogo cobre o piloto (item 13) | template por organização |

## Rationale

- **FK composta em vez de trigger que consulta outras tabelas:** é declarativa,
  vale contra SQL direto e já é o desenho do projeto.
- **Uma linha com colunas de início e fim, sem tabela de transições:** há no
  máximo duas transições por assessment, e a trilha de auditoria já guarda a
  sequência.
- **Catálogo em código:** só há um consumidor, e a cópia por assessment já
  resolve o histórico. Uma tabela de templates teria CRUD, permissões e UI sem
  demanda comprovada.

## Alternatives Considered

| Alternativa | Por que não |
|---|---|
| `application_id` em `api_specification_versions` | a tabela é append-only; o backfill exigiria desligar o trigger, e a FK em cadeia dispensa a coluna |
| Validar a compatibilidade só na Action | seeders, tinker e jobs ignoram a Action (ADR-0012) |
| Apontar para o Environment sem copiar o escopo | editar o ambiente reescreveria a autorização passada |
| Versionar o Environment | resolve mais que o necessário; a cópia basta |
| Pacote de máquina de estados | quatro estados e três transições cabem num enum |
| Reabrir `completed` | o relatório (P7) é um snapshot dele; reabrir mudaria o que foi entregue |
| Checklist por endpoint | até 2.000 operações por versão; o P5 liga o finding ao endpoint |
| Generalizar `SecurityTestRun` | proibido pelo modelo de segurança |

## Consequences

### Positive

- "O que foi testado, com qual autorização e contra qual contrato?" tem
  resposta que o banco não deixa mudar.
- O P5 recebe um pai estável para os findings.

### Negative

- Três `UNIQUE` a mais em tabelas do P2 e do P3.
- Um rascunho com ambiente ou versão errados precisa ser cancelado.
- Projeto arquivado congela assessments em andamento até o restore.

## Security Impact

Testes obrigatórios, exigidos pelo JUDGE do P4-T08:

- as cinco combinações inválidas do item 3, por SQL direto;
- transições inválidas (todas as combinações de estado × Action) → 409, e por
  SQL direto, recusadas pelo trigger;
- editar o Environment depois do `start` não muda o assessment;
- `start` com hash vencido, responsável inativo, janela fechada ou ancestral
  arquivado → 409, sem gravação nem auditoria de sucesso;
- member não inicia nem conclui, e cancela só o que criou;
- IDOR em cada rota: assessment e item de outro tenant → 404; item de outro
  assessment do mesmo tenant → 404;
- `status`, vínculos e autoria no payload são ignorados (mass assignment);
- `complete` com item pendente → 409; item não muda depois do fim;
- `notes`, escopo e motivo de cancelamento ausentes da trilha.

## Engineering Gate (previsto)

| Componente | Precisa existir? | Já existia? | Laravel/PHP/PostgreSQL resolve? | Precisa ser vulnerável de verdade? | Decisão |
|---|---|---|---|---|---|
| `assessments` | sim, é a fase | não | FK composta e CHECK | não se aplica | criar (T02) |
| `assessment_checklist_items` | sim, cópia por assessment | não | — | não se aplica | criar (T07) |
| `napi_guard_assessment_history()` | sim, as funções atuais congelam sempre, e não por estado | parcialmente | trigger | não se aplica | criar (T03) |
| Trigger de vínculos e de DELETE | sim | sim | — | não se aplica | reutilizar |
| `AssessmentStatus` (enum) | sim | não | enum e cast | não se aplica | criar |
| Tabela de transições | não | `audit_logs` | — | não se aplica | não criar |
| Pacote de máquina de estados | não | — | enum | não se aplica | não adotar |
| Templates de checklist | não | — | — | não se aplica | não criar |
| Coluna de tipo | não | — | default em migration futura | não se aplica | não criar (decisão E) |

## References

- [ADR-0008](ADR-0008-layered-authorization-model.md), [ADR-0011](ADR-0011-multi-tenant-organization-context.md),
  [ADR-0012](ADR-0012-project-tree-tenant-integrity.md), [ADR-0013](ADR-0013-abuse-limits-and-expensive-operations.md),
  [ADR-0014](ADR-0014-api-specification-versioning.md)
- [Roadmap, P4](../../product/roadmap.md), [Modelo de produto](../../product/product-model.md),
  [Modelo de segurança](../../product/security-product-model.md)
- [PTES, Pre-engagement Interactions](https://pentest-standard.readthedocs.io/en/latest/preengagement_interactions.html)
  (escopo e regras de engajamento antes do teste)
- [OWASP API Security Top 10 2023](https://owasp.org/API-Security/editions/2023/en/0x11-t10/)
- [Laravel 13: pessimistic locking](https://laravel.com/docs/13.x/queries#pessimistic-locking),
  [enum casting](https://laravel.com/docs/13.x/eloquent-mutators#enum-casting) e
  [scoped bindings](https://laravel.com/docs/13.x/routing#implicit-model-binding-scoping)
