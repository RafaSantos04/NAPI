# ADR-0016 — CI dos quality gates no GitHub Actions

[← ADRs](README.md) · [Quality gates](../../../.engineering/management/QUALITY_GATES.md) · [Workflow](../../../.engineering/management/WORKFLOW.md#4-integration) · [ENG-FIND-001](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-001)

## Status

Accepted (PLATFORM-01, 2026-12-07). Engineering Owner: Rafael, 2026-12-07.
Proposto no PLATFORM-01 com a decisão do Engineering Owner de 2026-12-07;
a decisão 8 foi atualizada pelas notas finais do mesmo dia. Conferido item
a item pela Engineering Assurance e revisado pela Security Assurance antes
do merge.

- as [decisões confirmadas](#decisões-confirmadas) e o N5 do
  [Security Impact](#security-impact) são decisões do Owner;
- os [detalhes de implementação](#detalhes-de-implementação) são escolhas
  que a decisão deixou ao implementador, pedidas pela revisão da proposta
  (notas N1–N8); não são decisões do Owner.

Atualização de 2026-12-09, sem mudança de decisão
([GOVERNANCE.md §6.2](../../../.engineering/management/GOVERNANCE.md#62-adr-amendments)):
os quatro critérios da decisão 8 têm evidência real, `Quality gates` é check
exigido do `main` (ruleset do repositório "Quality Gate Rules") e o
[ENG-FIND-001](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-001)
está RESOLVED. Os gates são ENFORCED na integração no `main`, dentro do
limite do [Security Impact](#security-impact). Detalhes em
[Operação](#operação).

## Context

- **Sem CI** ([ENG-FIND-001](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-001)).
  `composer lint`, `composer analyse` e `composer test` são REQUIRED, rodados
  à mão. O resultado relatado por um agente é evidência, não enforcement, e
  um commit pode chegar ao `main` e à imagem de produção sem nenhum gate.
- O remoto é o GitHub (`origin`) e só existe a branch `main`.
- Linha de base local verificada: PHP 8.4.27, PostgreSQL 17.2 (`napi_test`),
  973 testes em cerca de 248 s.
- A versão do PostgreSQL de produção não está documentada
  ([ENG-FIND-034](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-034)).
- `composer test` roda sob o timeout de processo de 300 s do Composer
  ([ENG-FIND-033](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-033)).
- Um serviço de CI é uma dependência de infraestrutura nova: R4
  ([RISK_MATRIX.md](../../../.engineering/management/RISK_MATRIX.md#r4--architectural),
  Constituição ENG-006).

## Decision

Um workflow, `.github/workflows/ci.yml`, com um job:

| Item | Valor |
|---|---|
| Workflow | `name: CI` |
| Job | id `quality-gates`, `name: Quality gates` |
| Check exigido no `main` | **`Quality gates`** (na PR aparece como `CI / Quality gates (pull_request)`) |
| Gatilhos | `pull_request` com destino `main`; `push` no `main`. Nunca `pull_request_target` |
| Permissões | `permissions: contents: read`; nenhum secret |
| Runner | `ubuntu-24.04`, hospedado pelo GitHub (ver [Security Impact](#security-impact), N5), com o job no container `php:8.4.27-cli-bookworm` |
| Banco | serviço `postgres:17`, `POSTGRES_DB=napi_test`, `POSTGRES_HOST_AUTH_METHOD=trust`, health check `pg_isready`, host `postgres` |
| Ambiente do job | `DB_HOST=postgres`, `DB_PORT=5432`, `DB_USERNAME=postgres`, `DB_PASSWORD=""`, `COMPOSER_PROCESS_TIMEOUT=0`, `COMPOSER_ALLOW_SUPERUSER=1` |
| Limite | `timeout-minutes: 30` |

Passos, em ordem, no shell `bash` (`-eo pipefail`):

1. pacotes do sistema e extensões PHP (`intl`, `pdo_pgsql`, `zip`);
2. Composer 2.8.12, com o SHA-256 conferido contra o valor fixado no
   workflow;
3. `actions/checkout`, fixado por SHA de commit, `persist-credentials: false`;
4. `cp .env.example .env`;
5. `composer install --no-interaction --prefer-dist --no-progress` (do
   `composer.lock`, com dev);
6. `php artisan key:generate` (chave efêmera, só no container);
7. `composer lint`;
8. `composer analyse`;
9. `composer test`.

Os gates rodam em sequência, com o fail-fast normal: o primeiro passo que
falha encerra o job, que fica vermelho. Não há `continue-on-error` nem
nova tentativa.

Não são criados: cache, matriz, `concurrency`, workflows reutilizáveis,
composite actions, imagem própria, estágio de CI no `Dockerfile`, scripts
novos no `composer.json`, arquivo de ambiente commitado, upload de artefatos.

## Decisões confirmadas

Decisão do Engineering Owner de 2026-12-07 (PLATFORM-01), pontos que
vinculam este ADR:

| # | Decisão |
|---|---|
| 1 | GitHub Actions, Opção A: `php:8.4.27-cli-bookworm`; Composer 2.8 com verificação de integridade (checksum); `postgres:17` efêmero; sem credenciais de produção; sem secrets do repositório, salvo requisito futuro aprovado explicitamente. `postgres:17` foi aprovado por corresponder à linha de base local verificada; **não se afirma paridade com o PostgreSQL de produção** até a versão de produção ser confirmada de forma independente (ENG-FIND-034) |
| 2 | A CI V1 roda só `composer lint`, `composer analyse` e `composer test`. Não: limiar de cobertura, mutação, SAST, secret scanning, `composer audit` como gate bloqueante, frontend/npm, E2E, deploy, automação de release |
| 3 | Um workflow; lint → analyse → test; fail-fast normal, aceitável e preferido; sem complexidade para rodar os três depois de uma falha. Relatório paralelo ou independente é melhoria futura separada |
| 4 | Gatilhos: `pull_request` com destino `main` e `push` no `main`. `permissions: contents: read`. Sem `pull_request_target`. Nenhum secret exposto ao código da PR |
| 5 | Modelo de integração: branch da tarefa → push pelo Engineering Owner → Pull Request → CI → check exigido → merge pelo Engineering Owner → `main`. Agentes continuam sem push, sem merge e sem alterar a proteção de branch; entregam comandos e evidências. Depois da primeira execução bem-sucedida, o Owner configura o check como exigido no `main`, se a conta permitir. Se não for possível, a CI fica AUTOMATED, não ENFORCED, e o ENG-FIND-001 continua OPEN |
| 6 | Provedor e arquitetura da CI são decisão arquitetural R4; este registro não pode ficar Proposed indefinidamente e passa a Accepted pelo processo de ADR do repositório antes de ser tratado como autoridade de implementação. A Engineering Assurance revisa o ADR e a arquitetura propostos antes da implementação: com PASS, ou PASS WITH NOTES sem nova decisão do Owner, segue-se com a abordagem aprovada; com CHANGES REQUESTED ou BLOCKED — DECISION REQUIRED, o trabalho volta conforme a Governança e é escalado ao Owner quando uma nova decisão R4 for necessária |
| 7 | Correção de governança da rota de revisão da proposta R4 (ENG-FIND-032); registrada no [GOVERNANCE.md §13](../../../.engineering/management/GOVERNANCE.md#13-decision-log), fora desta CI |
| 8 | Atualizada pela decisão do Engineering Owner de 2026-12-07 (notas finais; [ENG-FIND-001](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-001)). O ENG-FIND-001 só pode ser marcado RESOLVED depois que existirem as quatro evidências reais: (1) o workflow executa com sucesso; (2) a branch aprovada produz `Quality gates` verde; (3) uma branch descartável com uma violação proposital e inofensiva produz vermelho; (4) `Quality gates` configurado como check exigido para integrar no `main`. Sem (4), o ENG-FIND-001 fica OPEN e a CI é AUTOMATED, não ENFORCED |
| 9 | Validação negativa pelo Owner, numa branch descartável com uma violação proposital e inofensiva do Pint; resultado esperado: CI vermelha; nunca no `main`; nunca mergeada |
| 10 | Continuam fora: ENG-FIND-002; comportamento de migrations em produção; `db:seed --force`; código de produto; dependências da aplicação; topologia Docker de produção; deploy e automação de release. Nenhuma outra decisão R4 fica aprovada implicitamente |

## Detalhes de implementação

Escolhas dentro da decisão, pedidas pelas notas da revisão da proposta:

| Nota | Escolha | Motivo |
|---|---|---|
| N1 | **Composer 2.8.12**, SHA-256 `f446ea719708bb85fcbf4ef18def5d0515f1f9b4d703f6d820c9c1656e10a2f2`, conferido com `sha256sum --check` antes de instalar | 2.8.12 é a última tag `2.8.x` de `composer/composer` (`git ls-remote --tags`, 2026-12-07). Fonte do hash: `https://getcomposer.org/download/2.8.12/composer.phar.sha256sum`, conferido no mesmo dia contra o `composer.phar` baixado de `https://getcomposer.org/download/2.8.12/composer.phar`. O canal estável atual do Composer é 2.11; a linha 2.8 é a da decisão e a do `Dockerfile` (`composer:2.8`) |
| N2 | `COMPOSER_ALLOW_SUPERUSER=1` no ambiente do job | o container roda como root; sem a variável, o Composer desativa plugins, entre eles o do Pest. O `Dockerfile` de produção faz o mesmo |
| N3 | **Lista mínima:** `intl pdo_pgsql zip`, com `libicu-dev libpq-dev libzip-dev` | o `composer.lock` não exige nenhuma extensão fora das que a imagem CLI oficial já traz; `curl`, `dom`, `mbstring` e `xml` da lista do `Dockerfile` já vêm compiladas na imagem, e `opcache` não atua no CLI (`opcache.enable_cli` desligado por padrão). `pdo_pgsql` é o driver do banco; `zip` permite ao Composer extrair os pacotes dist; `intl` está carregada em produção: com ela, os polyfills do lock (`symfony/polyfill-intl-grapheme`, `-idn`, `-normalizer`) ficam inativos e o `Illuminate\Support\Number` funciona, como em produção. Uma extensão exigida pelo lock que faltar faz o `composer install` falhar (vermelho, nunca falso verde). Paridade completa de extensões não tornaria a CI igual à produção: a produção roda Apache com `docker/php-production.ini` |
| N4 | **Sem `git` no container; o checkout usa o fallback da API REST** e não cria `.git` | `pint --test`, `phpstan` e `pest` não usam `.git`, e nenhum código ou teste chama `git`. Sem `git`, não há o erro de "dubious ownership" que o `git` dá em jobs de container quando o dono do workspace não é o usuário do processo. O arquivo baixado é o do commit testado; caminhos marcados `export-ignore` no `.gitattributes` (`/.github`, `CHANGELOG.md`, `.styleci.yml`) podem faltar, e nenhum é usado pelos gates. Sem `git`, o Composer não tem o fallback para fonte: se um dist falhar, o job falha |
| N5 | Workflow `CI`, job `quality-gates`, nome **`Quality gates`** | o check exigido refere-se ao nome do job. **Renomear o workflow ou o job quebra o check exigido sem aviso**; renomear só junto com a configuração da proteção de branch e uma revisão deste ADR. O nome também está em [QUALITY_GATES.md](../../../.engineering/management/QUALITY_GATES.md) |
| N6 | A execução local dos gates pelo Quality Engineer continua obrigatória | a CI só roda depois do push do Owner; o resultado dela é evidência adicional, não substitui a execução local ([WORKFLOW.md §7](../../../.engineering/management/WORKFLOW.md#7-roles-and-instances)) |
| N7 | Validação negativa por PR a partir de branch descartável | ver [Operação](#operação) |
| N8 | O ambiente do job não define nenhuma chave do `<env>` do `phpunit.xml` (`APP_ENV`, `APP_MAINTENANCE_DRIVER`, `BCRYPT_ROUNDS`, `BROADCAST_CONNECTION`, `CACHE_STORE`, `DB_CONNECTION`, `DB_DATABASE`, `MAIL_MAILER`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, `PULSE_ENABLED`, `TELESCOPE_ENABLED`, `NIGHTWATCH_ENABLED`) | sem `force="true"`, uma variável do job sobrescreveria o valor do `phpunit.xml` |
| — | `timeout-minutes: 30` | `COMPOSER_PROCESS_TIMEOUT=0` tira o limite do Composer (ENG-FIND-033); o limite do job o substitui |
| — | `actions/checkout@fbc6f3992d24b796d5a048ff273f7fcc4a7b6c09` (tag `v5.1.0`), `persist-credentials: false` | SHA resolvido com `git ls-remote` em 2026-12-07; a tag é leve e aponta para o commit. Um SHA não muda se a tag for movida. Sem `.git` (N4) o token não é gravado em lugar nenhum; `persist-credentials: false` mantém isso se o `git` for adicionado depois |
| — | `defaults.run.shell: bash` | o GitHub roda `bash --noprofile --norc -eo pipefail`: qualquer comando que falhe, inclusive dentro de um pipe, falha o passo |
| — | health check `pg_isready -h 127.0.0.1 -U postgres -d napi_test` | por TCP, o check só passa no servidor final; o servidor temporário da inicialização da imagem escuta só no socket local |
| — | `.env` copiado do `.env.example`, chave gerada por `key:generate` | o `.env` e a chave existem só no container do job e somem com ele; o `.env.testing` não é usado. O `.env.example` passa a ser entrada da CI: mudar nele um valor que os testes leem muda a CI |
| — | `memory_limit=512M` em `$PHP_INI_DIR/conf.d/zz-ci-memory.ini`, escrito no passo 1; só no container da CI. Acrescentado em 2026-12-07 (correção do PLATFORM-01), como detalhe de implementação que não muda decisão ([GOVERNANCE.md §6.2](../../../.engineering/management/GOVERNANCE.md#62-adr-amendments)) | a imagem não tem `php.ini`, e o `memory_limit` padrão é 128M. As primeiras execuções reais (47905233815, 47905522107) falharam no `composer analyse`: um worker do PHPStan atingiu 128M. Medição local com o tmpDir do PHPStan vazio: maior worker 156 MB com 4 workers e 162 MB com 2; processo único (`--debug`) 262 MB. 512M dá folga sobre todos esses picos e continua sendo um limite; `-1` esconderia um consumo descontrolado. Vale para os três gates na CI; o `composer.json`, o `phpstan.neon` e a execução local não mudam |

## Operação

Agentes não fazem push, merge nem alteram a proteção de branch. Os passos
abaixo são do Engineering Owner.

1. **Primeira execução.** O Owner faz push da branch da tarefa e abre a PR
   para o `main`; a CI roda. O resultado é anexado à entrega antes de a
   mudança ser considerada verificada (critérios 1 e 2 da decisão 8).
2. **Check exigido.** Depois da primeira execução verde, o Owner configura
   `Quality gates` como status check exigido do `main` (proteção de branch ou
   ruleset), se a conta permitir. Sem isso, a CI é AUTOMATED, não ENFORCED, e
   o ENG-FIND-001 continua OPEN (decisão 5).
3. **Validação negativa (decisão 9).** O gatilho `push` só existe para o
   `main`, então a validação negativa é uma PR para o `main` a partir de uma
   branch descartável, com uma violação proposital e inofensiva do Pint.
   Esperado: `Quality gates` vermelho no passo `composer lint`, sem rodar
   `composer analyse` nem `composer test`. A PR vermelha é a evidência do
   critério 3 da decisão 8. Para o critério 4, valem a configuração do check
   exigido e, junto com ela, um merge mostrado como bloqueado por ele, se a
   PR vermelha rodar depois de configurar o check, ou for repetida depois.
   Nunca no `main`; nunca mergeada; a PR é fechada e a branch apagada.
4. **Renomear** o workflow ou o job exige atualizar o check exigido no mesmo
   momento (N5 dos [detalhes de implementação](#detalhes-de-implementação)).
5. **Reverter.** A CI não toca dados nem produção. Remover ou corrigir o
   workflow é um commit de revert proposto ao Owner
   ([platform-release-engineer.md §9](../../../.engineering/agents/platform-release-engineer.md#9-failure-handling--rollback-protocol)).

**Execução registrada (2026-12-09).** Evidência lida com `gh` (somente
leitura) em 2026-12-09; horários em UTC. Registro completo no
[ENG-FIND-001](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-001).

- Passo 1: execuções verdes
  [48159158730](https://github.com/RafaSantos04/NAPI/actions/runs/48159158730)
  (PR #3) e
  [48159600881](https://github.com/RafaSantos04/NAPI/actions/runs/48159600881)
  (push no `main`), em 2026-12-08 (critérios 1 e 2).
- Passo 2: o Owner configurou o ruleset do repositório "Quality Gate Rules"
  (id 29124743, ativo, alvo a branch padrão `main`): bloqueia exclusão e
  push não fast-forward, exige PR (0 aprovações) e exige o check
  `Quality gates` do GitHub Actions, com a política estrita desligada; sem
  bypass, vale também para administradores. O endpoint da proteção de
  branch clássica continua respondendo 404 "Branch not protected": o
  mecanismo é o ruleset (critério 4).
- Passo 3: a PR
  [#6](https://github.com/RafaSantos04/NAPI/pull/6), da branch descartável
  `ci-negative-style-check` (head `4c96c22`), troca `! $request` por
  `!$request` em dois pontos de um arquivo. É PHP válido (`php -l` sem erro)
  e uma violação pura da regra `not_operator_with_successor_space` do Pint,
  como pede a decisão 9. A execução
  [48369810813](https://github.com/RafaSantos04/NAPI/actions/runs/48369810813)
  ficou vermelha em `composer lint` ("391 files, 1 style issue"), sem rodar
  `composer analyse` nem `composer test`, e o GitHub mostra o merge como
  bloqueado (`BLOCKED`) (critérios 3 e 4). O Engineering Owner fechou a PR
  #6 sem merge (2026-12-09T18:12:10Z) e apagou a branch.
- Validação anterior, adicional: a PR
  [#5](https://github.com/RafaSantos04/NAPI/pull/5), da branch descartável
  `platform-01-ci-rules-quality-gate`, também ficou vermelha em
  `composer lint`
  ([48364076720](https://github.com/RafaSantos04/NAPI/actions/runs/48364076720))
  e bloqueada. A mudança dela era um erro de sintaxe do PHP, não uma regra
  de estilo: o Pint não conseguiu analisar o arquivo e falhou. O Owner
  fechou a PR #5 sem merge em 2026-12-09T17:42:28Z e apagou a branch.

## Rationale

- **GitHub Actions:** o remoto já é o GitHub; não há conta, servidor nem
  serviço novo de runtime. Cada execução recebe um container e um banco
  novos.
- **Imagem oficial `php:8.4.27-cli-bookworm`:** mesma versão do PHP e mesma
  base Debian da imagem de produção, com o mesmo `docker-php-ext-install` do
  `Dockerfile`. A única action de terceiros é `actions/checkout`.
- **`postgres:17`:** é a versão da linha de base local (17.2). Nada aqui diz
  que é a versão de produção (ENG-FIND-034).
- **Sequência e fail-fast:** o gate mais barato primeiro; um job vermelho
  basta para bloquear quando o check for exigido.
- **Ambiente mínimo:** só o que o `phpunit.xml` e o `.env.example` não
  definem para esta topologia (host, usuário e senha do banco) e o que o
  Composer precisa como root.

## Alternatives Considered

| Alternativa | Por que não |
|---|---|
| Action de terceiros para instalar PHP (ex.: `setup-php`) | mais uma action de terceiros na cadeia de suprimentos; a Opção A aprovada usa a imagem oficial |
| Estágio de CI no `Dockerfile` ou imagem própria | muda arquivos de Docker, fora do escopo (decisão 10) |
| Cache de dependências, matriz, `concurrency` | fora da V1 aprovada |
| Jobs paralelos para relatar os três gates | melhoria futura separada (decisão 3) |
| `pull_request_target` | roda com permissões e secrets do repositório sobre o código da PR; proibido (decisão 4) |
| `composer audit` como gate | excluído da V1 (decisão 2); continua AVAILABLE |
| Extensões idênticas às do `Dockerfile` | compila de novo extensões que a imagem já tem e não torna a CI igual à produção (N3) |
| Instalar `git` antes do checkout | exigiria tratar o "dubious ownership" do container e não serve a nenhum gate (N4) |

## Consequences

### Positive

- Os três gates rodam fora da sessão do agente em toda PR para o `main` e em
  todo push no `main`.
- O Owner vê o resultado na PR antes do merge.
- Base do check exigido que torna os gates ENFORCED na integração no `main`
  (configurado em 2026-12-09; ver [Operação](#operação)). O check exigido
  informa o resultado do código da própria PR: barra erros honestos e
  regressões, mas não uma PR escrita para derrotá-lo, e contra essa o
  enforcement depende da revisão do Owner de toda PR antes do merge (ver
  [Security Impact](#security-impact)).

### Negative

- Até 2026-12-09, quando o check passou a ser exigido, um check vermelho não
  impedia merge nem push direto: AUTOMATED, não ENFORCED. O ruleset exige 0
  aprovações, então a revisão antes do merge continua regra de processo: o
  Engineering Owner, sozinho, não aprova a própria PR. A política estrita
  (branch atualizada com o `main`) está desligada: uma PR testada sobre um
  `main` anterior pode ser mergeada, e o resultado do merge só é conferido
  depois, pelo push no `main`, sem bloquear.
- Dependência da disponibilidade do GitHub Actions e dos minutos da conta.
- Sem cache, cada execução instala extensões e todas as dependências; mais a
  suíte, de cerca de quatro minutos.
- `php:8.4.27-cli-bookworm` e `postgres:17` são tags, não digests; `postgres:17`
  acompanha as versões 17.x.
- O Composer baixa os pacotes sem token. Se o GitHub limitar downloads
  anônimos, o job falha (vermelho, não falso verde) e a correção pede nova
  decisão, porque usar um token expõe credencial ao código da PR (decisão 4).
- Composer 2.8.12 na CI e 2.10 na máquina local de desenvolvimento.
- O banco da CI difere do `napi_test` local em locale e fuso horário. No
  local (consulta de 2026-12-07): `datcollate` e `datctype`
  `Portuguese_Brazil.1252` e `TimeZone` `America/Sao_Paulo`, padrão do
  servidor, porque a conexão `pgsql` não define fuso. Na CI valem os padrões
  da imagem `postgres:17`, presumivelmente `en_US.utf8` e `UTC` (**não
  verificado**). Na CI o papel é o superusuário `postgres`; o papel que o
  `composer test` usa localmente não foi verificado. Um teste sensível a
  locale, ordenação ou fuso pode ficar vermelho na primeira execução, nunca
  falso verde. Uma correção dentro desta decisão seria configuração do
  serviço (ex.: `POSTGRES_INITDB_ARGS` ou `TZ`); mudar teste ou código de
  produto está fora do PLATFORM-01.

## Security Impact

Para a Security Assurance:

- `permissions: contents: read`; nenhum secret; sem `pull_request_target`.
  PRs de fork recebem o token só de leitura e nenhum secret.
- O código da PR (scripts e plugins do Composer, testes) roda com esse token
  de leitura. O checkout não grava o token: não há `.git` (N4) e
  `persist-credentials: false`.
- O `composer.phar` é conferido por SHA-256 fixado no workflow; o checkout é
  fixado por SHA de commit.
- As imagens são fixadas por tag, como aprovado; fixar por digest é ponto de
  revisão.
- `POSTGRES_HOST_AUTH_METHOD=trust` vale só na rede efêmera do job, num
  banco sem dados reais, destruído ao fim.
- A `APP_KEY` é gerada por execução, não é impressa (`key:generate` não a
  mostra) e não sai do container.
- Nenhuma credencial de produção, nenhum `.env` real, nenhum acesso ao
  servidor.
- **Limite do check exigido.** Num `pull_request`, o job executa o conteúdo
  da própria PR, e **todo conteúdo executado pode deixar `Quality gates`
  verde** sem que os gates reais passem. Exemplos, não uma lista exaustiva:
  - o workflow, por exemplo com um passo `run: "true"` ou `continue-on-error`,
    e um segundo workflow, adicionado pela PR, com um job chamado
    `Quality gates`, que satisfaria um check exigido casado pelo nome;
  - todo o `composer.json`, não só os scripts `lint`, `analyse` e `test`, e o
    `composer.lock`, que escolhe o Pint, o PHPStan e o Pest que rodam;
  - as configurações dos gates: `phpunit.xml`, `pint.json`, `phpstan.neon`;
  - os testes, inclusive `tests/Pest.php` e `tests/TestCase.php`: um arquivo
    de teste que só contém `<?php exit(0);` encerra a suíte com código 0
    mesmo com outro teste falhando, sem tocar em nenhum arquivo de
    configuração (reproduzido localmente pelo Quality Engineer com PHPUnit
    12.5.33 e com Pest 4.7.8; não foi demonstrado no GitHub);
  - o código da aplicação carregado pelo `package:discover`, pelo
    `key:generate` ou pela suíte.

  Consequência: o check exigido informa o resultado do código da própria PR.
  Ele barra erros honestos e regressões, mas não resiste a uma PR escrita
  para derrotá-lo. Contra isso, o enforcement depende da revisão do
  Engineering Owner de toda PR antes do merge. O Engineering Owner aceitou
  esse limite residual em 2026-12-07 (ENG-FIND-001).

Fatos do desenho aprovado, apontados pela Security Assurance (N2), e a regra
do runner (N5), decidida pelo Engineering Owner em 2026-12-07. Os fatos não
são novas decisões do Owner:

- **N2 (fato).** O checkout não gravar o token não impede o código da PR de
  obter o `GITHUB_TOKEN` do job: pelo socket do Docker ou pela memória do
  runner, ele pode ler o token, que é só de leitura e vale até o fim do job,
  no máximo 30 minutos (`timeout-minutes`). É aceitável porque o token é só
  de leitura e o job não tem secrets. Consequência: qualquer credencial que
  um dia for adicionada a este job fica exposta ao código da PR.
- **N2 (fato, runtime).** Pelo mesmo caminho, o código da PR pode obter o
  `ACTIONS_RUNTIME_TOKEN` do runner, que dá acesso aos serviços de artefatos
  e de cache do GitHub Actions. Este workflow não tem consumidor deles: não
  usa cache nem upload de artefatos.
- **N5 (decisão do Engineering Owner, 2026-12-07).** O PLATFORM-01 usa
  runners hospedados pelo GitHub. Passar para um runner self-hosted é uma
  nova decisão de infraestrutura e de segurança e segue o processo R4
  aplicável.

## Engineering Gate

| Componente | Precisa existir? | Já existia? | GitHub/Laravel/PHP resolve? | Decisão |
|---|---|---|---|---|
| `.github/workflows/ci.yml` (workflow `CI`, job `Quality gates`) | sim: ENG-FIND-001 e decisão do Owner | não | GitHub Actions, sem action além do checkout | criar |
| Scripts de gate no `composer.json` | não | `lint`, `analyse`, `test` | — | reutilizar, sem mudança |
| Imagem própria ou estágio no `Dockerfile` | não | imagem oficial do PHP | `docker-php-ext-install` | não criar |
| Composite action ou workflow reutilizável | não; um único job | — | — | não criar |
| Cache de dependências | não na V1 | — | — | não criar |
| `.env` de CI commitado | não | `.env.example` | `cp` e `key:generate` | não criar |
| Upload de artefatos | não | log do job | — | não criar |

## References

- [ENG-FIND-001](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-001),
  [ENG-FIND-033](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-033),
  [ENG-FIND-034](../../../.engineering/management/ENGINEERING_FINDINGS.md#eng-find-034)
- [QUALITY_GATES.md](../../../.engineering/management/QUALITY_GATES.md),
  [WORKFLOW.md §4](../../../.engineering/management/WORKFLOW.md#4-integration),
  [GOVERNANCE.md §8, §10, §13](../../../.engineering/management/GOVERNANCE.md#13-decision-log)
- [ADR-0002](ADR-0002-postgresql.md) (PostgreSQL também nos testes)
- [GitHub Actions: sintaxe de workflow](https://docs.github.com/en/actions/writing-workflows/workflow-syntax-for-github-actions),
  [jobs em container](https://docs.github.com/en/actions/writing-workflows/choosing-where-your-workflow-runs/running-jobs-in-a-container),
  [proteção de branch](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/about-protected-branches)
- [Composer: download e checksums](https://getcomposer.org/download/)
