# Auditoria do estado atual

[← Produto](README.md) · [Modelo de produto](product-model.md) · [Fases existentes](../phases/README.md)

Auditoria inicial realizada em 25/10/2026 contra o commit `6ff5cdd` e
atualizada após P1, após P2 (27/10/2026), após o P2.5 (30/10/2026) e após o
backend do P3 (19/11/2026).

## Baseline verificado

| Evidência | Resultado |
|---|---|
| Rotas próprias | 103 (`php artisan route:list --except-vendor`) |
| Models / migrations / Actions | 18 / 28 / 42 |
| Testes | 973, 4.851 assertions após o P4-T02 (871 após o JUDGE do P3, 682 após o P2.5) |
| Formatação | `composer lint` aprovado |
| Análise estática | `composer analyse` aprovado, sem erros |
| Stack instalada | Laravel 13.42, PHP 8.4.27, Sanctum 4.3, PostgreSQL, Pest 4.7 |

## Entregue no código

| Capacidade | Evidência | Situação para o produto |
|---|---|---|
| IAM | `User`, `Profile`, `Menu`, matriz de permissões, Policies, abilities de token e invariantes | fundação reutilizável |
| API REST v1 | autenticação Bearer, CRUD de usuários/perfis/menus, tokens e Resources | adapter reutilizável; contrato ainda não é OpenAPI |
| Admin Blade | sessão web, usuários, perfis, matriz e menus | permanece como backoffice interno |
| Autorização em camadas | ADR-0008 e suíte `Feature/Security` | regra obrigatória para os novos domínios |
| Domínio compartilhado | API e Blade chamam as mesmas Actions/Policies (ADR-0009) | padrão a preservar |
| Auditoria | eventos auditáveis, tenant opcional e `audit_logs` atômicos e append-only | base reutilizável |
| Security Lab | IDOR/BOLA e Mass Assignment, dados sintéticos, flag e histórico | diferencial educacional reutilizável |
| Qualidade | Pest, PostgreSQL real, Pint, Larastan e strict mode | baseline forte para evolução |
| Tenancy P1 | Organization, Membership, contexto por rota, permissions contextuais, invariante de owner | fundação dos agregados comerciais |
| Árvore P2 | Project, Application, Environment com FK composta, trigger de imutabilidade, arquivamento, papel `manager`, responsável e escopo autorizado | base para inventário OpenAPI e assessments |
| Security gate P2.5 | proteção de credenciais única admin × API, limiter por usuário, conta privilegiada com token só no admin e senha reconfirmada, corpo até 64 KB, UTF-8, tetos de lista e senha (ADR-0013) | pré-requisito cumprido para o import OpenAPI do P3 |
| Inventário P3 | especificação por Application, versão imutável com o original, import JSON/YAML sem rede (lock, cotas, idempotência, recusa auditada) e inventário de endpoints por versão (ADR-0014) | base dos assessments do P4 |
| Assessment P4 (T02 a T04) | tabela `assessments` com FK composta Environment × versão, CHECKs de estado e vínculos imutáveis (ADR-0015); Actions de criar, editar e cancelar, permissions `assessments.*`, `AssessmentPolicy` e cinco rotas na API; `start` e `complete` seguem internos, sem rota nem permission | base do escopo com hash (T06) e do checklist (T07) |
| Visual foundation P2.6 | tokens Cyber Zinc & Emerald, marca local, evolução do shell, home do admin e landing institucional pública | trilha em andamento; preserva o Blade como backoffice e o Vue para o P13 |

As Fases 4.3 e 4.4 estão implementadas. O texto original do novo roadmap as
marcava como planejamento, mas os commits `833e0dd` a `051b2c0`, as rotas,
os controllers e os testes comprovam a entrega.

## Ainda não existe

- allowlist executável de alvo (o escopo autorizado do P2 é registro humano);
- projeção de parâmetros, bodies, responses e tags do contrato (o original
  já fica guardado em cada versão);
- fluxo de assessment de cliente (só a tabela existe), finding comercial,
  evidência ou reteste;
- filas/processamento assíncrono em uso, storage de evidências ou workers
  isolados;
- frontend Vue, dashboard SaaS ou autenticação decidida para esse frontend;
- relatórios, links compartilháveis, planos, limites, billing ou integrações
  CI/CD.

Uma busca pelos conceitos comerciais no código não encontrou implementação.
As ocorrências de “finding” existentes pertencem ao Reality Check interno em
`docs/findings`, não a um domínio de findings de clientes.

## Reutilizar, evoluir, criar, não misturar

| Tratamento | Componentes |
|---|---|
| Reutilizar | identidade global `User`, Actions/DTOs, Policies, eventos/auditoria, PostgreSQL, API versionada, backoffice Blade e práticas de teste |
| Evoluir | rate limits; contrato JSON; filas; storage; observabilidade |
| Criar | Assessment, Finding, Evidence, Retest, Report e frontend SaaS |
| Não misturar | `SecurityTestRun` com assessment/check real; `SecurityLabResource` com alvo/evidência de cliente; `Profile/Menu` globais com papéis de tenant sem ADR; Blade interno com a experiência do cliente |

## Dívidas que viram gates do produto

Os gates de abuso FIND-016, FIND-018 e FIND-026 foram resolvidos no P2.5. A
exposição pública agora segue a
[revisão de deploy](../security/public-deployment-review.md), inclusive proxy
confiável específico, TLS, isolamento de portas, backup e bootstrap do admin.
Continuam relevantes:

- FIND-024 enquanto o Security Lab existir (ele permanece desligado em
  produção);
- parcelas abertas de FIND-012, 015 e 020, conforme o recurso que as acionar;
- os riscos operacionais e de MFA registrados na revisão de deploy.

FIND-008 é bloqueador antes de qualquer funcionalidade que leia, pesquise ou
exiba CPF. O MVP não precisa usar CPF e não deve ampliar essa superfície.

## Conclusão da auditoria

O repositório tem um boundary multi-tenant testado e a árvore Project →
Application → Environment com isolamento garantido pelo banco. O P2.5
fechou o gate de abuso (credenciais, rate limiting, corpo e entrada) e o P3
entregou o inventário OpenAPI versionado. Ele ainda não é um produto de API
security para clientes: do assessment existem o modelo e a API de criar, editar, listar e cancelar, e não há finding
nem frontend comercial.
Os próximos agregados reutilizam a FK composta do ADR-0012.

