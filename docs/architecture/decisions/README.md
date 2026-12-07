# Architecture Decision Records

[← Documentação](../../README.md) · [Visão geral](../overview.md)

Um ADR registra uma decisão arquitetural, o contexto em que foi tomada, as
alternativas e as consequências. ADRs aceitos não são reescritos: se uma
decisão mudar, cria-se um novo ADR com status `Supersedes ADR-XXXX` e o antigo
passa a `Superseded by ADR-YYYY`.

## Sobre a motivação histórica

Os ADRs 0001 a 0004 foram escritos **retroativamente** na Fase 3.1. O
repositório mostra *o que* foi implementado, mas raramente registra *por que*.
Nesses casos o ADR diz explicitamente que não há evidência da motivação
original e descreve apenas as propriedades arquiteturais que a escolha
proporciona. Quando há evidência (comentário no código, mensagem de commit ou
decisão registrada na Fase 3), ela é citada.

## Índice

| ADR | Decisão | Status |
|---|---|---|
| [ADR-0001](ADR-0001-laravel.md) | Laravel 13, com `bootstrap/app.php` e sem `Kernel.php` | Accepted |
| [ADR-0002](ADR-0002-postgresql.md) | PostgreSQL com ULIDs, `citext`, `jsonb` e integridade referencial no banco | Accepted |
| [ADR-0003](ADR-0003-sanctum.md) | Sanctum com tokens opacos por usuário, expiração global de 7 dias e prefixo `napi_` | Accepted (complementado na Fase 3.2) |
| [ADR-0004](ADR-0004-policy-based-authorization.md) | Policies como camada de autorização por instância | Superseded by ADR-0008 |
| [ADR-0005](ADR-0005-event-driven-audit.md) | Auditoria de operações IAM como reação síncrona a eventos de domínio | Accepted (evoluído na Fase 3.2) |
| [ADR-0006](ADR-0006-route-permission-matrix.md) | Matriz perfil × menu como autorização por rota, negando com 404 | Superseded by ADR-0008 |
| [ADR-0007](ADR-0007-dto-action-boundary.md) | DTO + Action apenas para casos de uso com regra de negócio | Accepted (complementado nas Fases 4.2, 4.3 e 4.4) |
| [ADR-0008](ADR-0008-layered-authorization-model.md) | Autorização em camadas: autenticação, ability do token, permissão funcional (`menus.key`), Policy e invariante de domínio | Accepted (Fase 3.2; adendo na revisão da Fase 4.4) |
| [ADR-0009](ADR-0009-web-session-and-bearer-adapters.md) | Sessão web (Blade) e Bearer (API) como adapters separados do mesmo domínio; sem SPA por cookie | Accepted (Fase 4.2) |
| [ADR-0010](ADR-0010-controlled-security-lab.md) | Security Lab controlado: código vulnerável só dentro de um caso de uso, alvos e personas sintéticos, feature flag desligada por padrão | Accepted (Fase 5.1, complementado na Fase 5.2) |
| [ADR-0011](ADR-0011-multi-tenant-organization-context.md) | Organization como tenant, Membership contextual, organização corrente explícita e invariante do último owner | Accepted (P1; catálogo de papéis e permissões estendido pelo ADR-0012) |
| [ADR-0012](ADR-0012-project-tree-tenant-integrity.md) | Project/Application/Environment com `organization_id`, FK composta e trigger de imutabilidade; papéis owner, manager e member; arquivamento pelo criador | Accepted (P2) |
| [ADR-0013](ADR-0013-abuse-limits-and-expensive-operations.md) | Proteção de credenciais única para admin e API (identidade, identidade + IP e IP, incremento atômico), senha de conta privilegiada só no admin, limiter por usuário, limite de corpo, UTF-8 e `max:`; política de operações caras para o P3 | Accepted (P2.5, JUDGE do T05) |
| [ADR-0014](ADR-0014-api-specification-versioning.md) | Especificação OpenAPI por Application, versão imutável e append-only com o original no PostgreSQL, import síncrono pelo corpo bruto (JSON/YAML) até 2 MB, sem `$ref` externo nem rede, rotas rasas, lock e cota por organização e por usuário, recusas auditadas; `$ref` recursivo aceito | Accepted (P3, JUDGE do T06; emendas do T07 e do T09) |
| [ADR-0015](ADR-0015-assessment-lifecycle-and-scope.md) | Assessment de um Environment contra uma versão da mesma Application (FK composta), lifecycle por Actions, cópia do escopo autorizado no início, checklist copiado e permissões `assessments.*` | Proposed (P4-T01; decisões confirmadas em 2026-12-02) |
| [ADR-0016](ADR-0016-ci-quality-gates-github-actions.md) | CI no GitHub Actions só para os quality gates: um workflow, `composer lint` → `composer analyse` → `composer test` em `php:8.4.27-cli-bookworm` com Composer 2.8 conferido por checksum e `postgres:17` efêmero, em PR e push para o `main`, `contents: read`, sem secrets; check `Quality gates` | Proposed (PLATFORM-01; decisão do Engineering Owner de 2026-12-07; passa a Accepted por aprovação do Owner antes do merge) |

## Template

```markdown
# ADR-000X — Título

## Status
Proposed | Accepted | Superseded by ADR-YYYY

## Context
## Decision
## Rationale
## Alternatives Considered
## Consequences
### Positive
### Negative
## Security Impact
## References
```
