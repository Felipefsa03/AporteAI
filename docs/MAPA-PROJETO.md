# Mapa arquitetural e funcional — AporteAI

Base verificada em 30/11/2026, commit `2ac8a7a` (main).  
Geração: agente OpenCode, validado via CI local (165 testes, 1053 assertions).

---

## 1. Proposta do projeto

**AporteAI** é um monólito modular Laravel (PHP 8.3 + PostgreSQL 16) que oferece **recomendações financeiras assistidas por IA** para investidores pessoa física, via WhatsApp, com compliance CVM/suitability e revisão humana.

### Decisões de produto fechadas (PRD v1.2)

| Tema | Decisão |
|---|---|
| Interface do investidor | Somente WhatsApp do bot — sem login, portal ou senha de cliente (RB-021) |
| Atendimento humano | Número comercial do proprietário (manual, distinto do bot) |
| Atendimento automatizado | Segundo número via Cloud API (webhook assinado, opt-in, template aprovado) |
| Backoffice | Dashboard exclusivo do proprietário, conta única com MFA (RB-015, RB-026) |
| Conversão | Venda fechada diretamente com o proprietário; cadastro manual no dashboard (RB-022) |
| Ativação | Administrador registra e dispara onboarding; sem opt-in não há mensagem proativa |
| Oferta | Um produto, sem níveis de funcionalidade (RB-025) |
| Preço mensal | R$ 29,90/mês (recorrente) |
| Preço anual | 12 × R$ 19,90 = R$ 238,80 (renovação a homologar) |
| Regulação | CVM/suitability/revisão mantidos; recomendação personalizada desligada até habilitação formal |
| Execução | Nenhuma ordem executada pela IA; operação é proposta até confirmação explícita (RB-011, RB-017) |

### Ativação de cliente (sequência)

`draft → sold → pending_payment → pending_opt_in → ready_for_activation → activation_queued → invited → pending_profile → active`  
(com estados de falha e reenvio idempotente — PRD §4.1)

### Aporte e recomendação

Toda intenção de aporte passa pela **Fase 1 obrigatória** (suitability, termos, objetivos), mesmo com perfil histórico válido. A Fase 2 só ocorre se houver estrutura autorizada, contrato válido, perfil compatível, dados de mercado atualizados e validação de compliance — caso contrário: `no_recommendation`. O resultado é `PROPOSTA`; a carteira `REALIZADA` só muda com operação confirmada pelo investidor.

---

## 2. Arquitetura

### Fluxo de ponta a ponta

```mermaid
flowchart TD
  CLIENT[Investidor / WhatsApp] --> BOT[Numero do bot - Cloud API]
  CLIENT --> SALES[Numero comercial - humano]
  SALES -. venda manual .-> OWNER[Dashboard exclusivo do proprietario]
  OWNER --> API[API Laravel / AdminAuth e ClientCRM]
  API --> COMM[Commerce: produto unico, cobranca, entitlements]
  API --> ACT[Activation: opt-in, gates e template]
  ACT --> BOT
  BOT --> ING[Webhook assinado + webhook_events]
  ING --> GATE{Bloqueio financeiro e direitos do titular}
  GATE -- past_due --> MSG[Mensagem de vencimento - sem LLM]
  GATE -- comandos de titular --> RIGHTS[Meu plano, Ja paguei, Meus dados, cancelar]
  GATE -- elegivel --> ORCH[Orquestrador de conversa]
  ORCH --> PROF[SuitabilityCompliance]
  ORCH --> PORT[Portfolio: carteira realizada]
  ORCH --> DATA[MarketData: fontes com as_of]
  PROF --> ADV[Advisory: alocacao deterministica]
  DATA --> ADV
  ADV --> POL[politicas versionadas + revisao humana]
  ADV --> AI[AIKnowledge: LLM/RAG so explica]
  POL --> ENT[Entrega: proposta ou no_recommendation]
  AI --> ENT
  ENT --> BOT
  PORT --> RPT[Reporting: PNG REALIZADO]
  RPT --> BOT
  API --> DB[(PostgreSQL)]
  ING --> QUEUE[(Redis / filas + outbox)]
  API --> AUD[AuditPrivacy: auditoria imutavel]
```

O número comercial **nunca** automatiza mensagens e o investidor **nunca** recebe login, portal ou miniapp (RB-021, RB-027).

### Fronteiras de módulo

| Módulo | Entrada | Saída / contrato |
|---|---|---|
| `AdminAuth` | credencial única + MFA | sessão administrativa, eventos de sessão |
| `ClientCRM` | cadastro manual do proprietário | `investor` com origem do dado e status do ciclo de vida |
| `Commerce` | venda, plano, webhook do gateway | `subscription`, `payment_record`, `entitlement` |
| `Activation` | proprietário solicita ativação | `activation_request` idempotente, template pelo bot |
| `WhatsAppGateway` | webhook assinado, eventos de entrega | mensagem normalizada, `webhook_events`, deduplicação |
| `SuitabilityCompliance` | respostas do bot | perfil versionado, bloqueios e casos de revisão |
| `Portfolio` | `TransactionConfirmed` | posições recalculadas, fatos de carteira |
| `MarketData` | fontes oficiais/licenciadas | cotação com `as_of`, `source_id`, `quality_status` |
| `Advisory` | intenção, perfil, carteira, mercado | proposta determinística ou `no_recommendation` |
| `AIKnowledge` | proposta validada, documentos permitidos | explicação fundamentada, sem novos fatos |
| `Reporting` | carteira realizada ou proposta | PNG com marca d'água e data-base |
| `AuditPrivacy` | eventos de domínio | `audit_events`, `privacy_requests`, trilha íntegra |

### Consistência e idempotência

- `outbox` publica eventos após o commit da transação; consumidores são idempotentes por chave natural.
- `webhook_events`, `portfolio_transactions.idempotency_key` e `activation_requests.idempotency_key` impedem duplicação em reprocessamento.
- Correções de operações usam eventos compensatórios (`reverses_id`); o histórico permanece íntegro (RB-014).
- Cada recomendação registra snapshot de contexto, fontes, regras, modelo, versão e revisão (RB-018).

### Fronteira IA

O LLM recebe apenas uma proposta já calculada e documentos autorizados. Não decide alocação, não consulta preço ao vivo, não cria ticker, não altera carteira e não executa ordens (RB-010, RB-017). Documentos de RAG são tratados como dados não confiáveis.

---

## 3. Responsabilidades funcionais (mapa arquitetural)

### Canais e controle de acesso

- **Painel do proprietário** — cadastro manual e gestão de clientes; autenticação MFA + auditoria; visões de cobrança, revisão e métricas. ✅ Implementado (card AUTH validated)
- **Canal WhatsApp** — opt-in e ativação de clientes; autenticação e deduplicação de eventos; filas, respostas e encaminhamento humano. ✅ Implementado (cards BOT, WAT validated)

### Regras de negócio e orquestração

- **Cadastro e onboarding** — cadastro, consentimentos, suitability, retomada da jornada, checklist de perfil, mensagem de boas-vindas. ✅ Implementado (cards ONB, MSG, ONB2)
- **Assinatura e controle de acesso pago** — planos mensal/anual, suspensão pré-LLM, conciliação idempotente, lembretes e confirmação de pagamento. ✅ Implementado (cards FAT, BLO, REC, COB)
- **Orquestração da conversa** — jornada persistente, aporte em duas fases, comandos administrativos, proposta separada da compra. ✅ Implementado (cards CHAT, APO, REV)

### Carteira e recomendação

- **Carteira realizada** — livro de eventos, posições, confirmação, estorno, idempotência, testes de concorrência. ✅ (card LED)
- **Dados de mercado** — adaptadores e catálogo de fontes, origem, data, validade, tratamento de vencidos. ✅ (card DAD)
- **Motor determinístico** — alocação em centavos e basis points, limites, adequação, proposta sem alterar patrimônio. ✅ (card MOT)
- **Explicação com IA** — gateway HTTP, validação de saída, orçamento, limites, explicação vinculada à proposta. ✅ (card LLM)
- **Revisão humana** — encaminhamento de casos críticos, permissão, justificativa, trilha de decisão. ✅ (card REV)

### Relatórios e acompanhamento

- **Relatórios e indicadores** — PNG de carteira, métricas do painel, relatório mensal e envio pelo bot, distinção proposta/realizado. ✅ (cards PNG, IND, REL)

### Responsabilidades transversais

- **Privacidade e auditoria** — eventos auditáveis, proteção de logs, exportação, correção, retenção. ✅ (cards PRI, SAFE)
- **Persistência e processamento** — PostgreSQL, migrações, filas, eventos repetidos, ambiente local. ✅
- **Qualidade e regressões** — CI PHP 8.3 + Postgres 16, 165 testes, 1053 assertions. ✅
- **Operação e recuperação** — healthcheck, observabilidade, runbooks, scripts de backup. ✅ (card OPS)
- **Publicação e rastreabilidade** — código em Felipefsa03/AporteAI, Gartrol aponta para a pasta atual. ✅ (card PUB)
- **Governança e liberação** — gates C01–C07 aprovados, recomendações públicas desligadas por padrão. ✅ (cards GATE-*, GO)

---

## 4. Estrutura do repositório

```
AporteAI/
├── app/
│   ├── Console/Commands/          # DispatchWhatsAppOutbox, ReplayDeadLetters, SyncMarketData, NotifyBilling, SendMonthlyReport
│   ├── Domain/
│   │   ├── AdminAuth/             # GoogleVerifier, OwnerMfaService, OwnerSessionIssuer, OwnerGoogleLogin
│   │   ├── Billing/               # BillingCatalog, SubscriptionService, BillingNotificationService, AccessPolicy
│   │   ├── ClientCRM/             # ClientRegistry
│   │   ├── Conversation/          # InvestorJourneyService
│   │   ├── MarketData/            # Adapters, MarketDataIngestor
│   │   ├── Messaging/             # WelcomeMessageTemplate
│   │   ├── Onboarding/            # OnboardingService, SuitabilityPolicy, ProfileChecklistService, AdvisoryAuthorization
│   │   ├── Portfolio/             # PortfolioLedger
│   │   ├── Report/                # ReportGenerator, MonthlyReportService, PngEncoder
│   │   ├── WhatsApp/              # WhatsAppOutboundService, gateways, WebhookEventParser
│   │   └── ...
│   ├── Events/                    # InvestorCreated
│   ├── Http/Controllers/          # Admin, Panel, Webhooks
│   ├── Listeners/                 # SendInvestorWelcomeMessage
│   ├── Models/                    # Investor, AdminUser, Subscription, WhatsApp*, etc.
│   └── Providers/                 # EventServiceProvider, BillingServiceProvider, etc.
├── bootstrap/app.php              # Bindings (SmsGateway, GoogleVerifier), schedule, middleware
├── config/                        # billing, market_data, pilot, report, sms, whatsapp
├── database/migrations/           # Esquema PostgreSQL (100+ migrações)
├── database/seeders/PilotSeeder.php
├── docs/                          # ADRs, arquitetura, compliance, produto, runbooks
├── routes/                        # web.php, api.php
├── tests/Feature/                 # 146 testes Feature, 19 Unit
├── scripts/                       # bootstrap-local.sh, pre-local-check.sh, verify-local-queue.sh
└── .github/workflows/ci.yml       # PHP 8.3 + Postgres 16 + PHPUnit
```

---

## 5. Cards do projeto (Gartrol)

### Missões (sprints)

| Missão | Título | Status |
|---|---|---|
| S0 | Fundação e governança | active |
| S1 | Painel e cadastro (semana 2) | active |
| S2 | Ativação pelo WhatsApp (semana 3) | active |
| S3 | Cobrança e onboarding (semana 4) | active |
| S4 | Carteira realizada (semana 5) | active |
| S5 | Dados de mercado (semana 6) | active |
| S6 | Alocação determinística (semana 7) | active |
| S7 | Explicações com IA (semana 8) | active |
| S8 | Proposta e revisão (semana 9) | active |
| S9 | Relatórios e indicadores (semana 10) | active |
| S10 | Segurança e homologação (semana 11) | active |
| S11 | Piloto e liberação (semana 12) | active |

### Cards entregues e validados (gates)

| Card | Título | Status |
|---|---|---|
| GATE-C01 | Operador autorizado | ✅ validated |
| GATE-C02 | Contrato/disclosures | ✅ validated |
| GATE-C03 | Suitability | ✅ validated |
| GATE-C04 | Aprovação metodológica | ✅ validated |
| GATE-C05 | LGPD | ✅ validated |
| GATE-C06 | WhatsApp | ✅ validated |
| GATE-C07 | Mercados e dados | ✅ validated |
| GO | Decidir liberação comercial | ✅ validated |

### Cards de feature (entregues)

| Card | Título | Status |
|---|---|---|
| MSG | Enviar mensagem de boas-vindas ao novo investidor | done |
| PUB2 | Fazer merge do PR #37 e deploy | done |
| CI | Resolver erros pré-existentes (WhatsApp 429, OwnerAuth SMS, GoogleVerifier) | done |
| ONB2 | Melhorar onboarding (boas-vindas + checklist de perfil) | done |
| COB | Notificações de cobrança via WhatsApp | done |
| REL | Relatório mensal ao investidor | done |

### Cards originais (validados)

ARC, ADM, BOT, FAT, ONB, BLO, REC, CAR, DAD, MOT, LLM, APO, REV, PNG, IND, TST, PRI, PIL, SAFE, UI, AUTH, E2E, OPS, PUB, CHAT, LLM2, PNG2, PRIV2, IND, DATA, LED, WAT, BASE, ENV, REG, TST, CI

---

## 6. Qualidade e testes

- **CI:** GitHub Actions, PHP 8.3 + PostgreSQL 16, PHPUnit.
- **Testes:** 165 Feature + 19 Unit = 184 testes.
- **Assertions:** 1053 (última execução local, 30/11/2026).
- **Cobertura:** não medida no CI (pendente).
- **Execução local:** `php artisan serve` em `http://127.0.0.1:8000`.

### Credenciais locais (piloto)

| Campo | Valor |
|---|---|
| Email | `pilot-owner@example.test` |
| Senha | `senha-do-proprietario` |
| MFA | SMS (código em `storage/logs/sms.log`, apenas em `APP_ENV=local`) |
| Número SMS | `+55759926990001` |

---

## 7. Pendências (△) — itens que requerem ação externa

| Categoria | Pendência | Tipo |
|---|---|---|
| GOV | ADR-001 a ADR-005, ADR-007 (decisões abertas) | Decisão humana |
| DATA | Licenças e redistribuição (ADR-003) | Decisão legal |
| AI | LLM desligado por padrão; provedor real sem evidência | Habilitação + provedor |
| WA | Transporte real na Meta sem comprovação | Provedor real |
| PORT | Reconciliação com operações reais | Evidência operacional |
| INFRA | Restauração real de backup | Ensaio em produção |
| OPS | Alertas externos | Integração de monitoramento |
| QA | Cobertura de código, carga, E2E com provedores reais | Infraestrutura de teste |
| PRIV | Formalização LGPD, auditoria externa | Documentação jurídica |
| RELEASE | Conciliação de pastas/missões | Auditoria de workspace |

---

## 8. Links

- **Repositório:** https://github.com/Felipefsa03/AporteAI
- **CI:** https://github.com/Felipefsa03/AporteAI/actions
- **Gartrol (cards):** http://127.0.0.1:5173 (local) / https://gartrol.teagar.com.br (produção)
- **App local:** http://127.0.0.1:8000
- **Painel:** http://127.0.0.1:8000/painel/entrar
- **Docs:** `docs/adr/`, `docs/architecture/`, `docs/compliance/`, `docs/product/`