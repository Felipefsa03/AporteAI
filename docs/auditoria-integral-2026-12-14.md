# Auditoria integral — AporteAI (FEL-36)

**Data:** 2026-12-14  
**Escopo:** CTO (arquitetura/qualidade), QA (testes/cobertura) e Security (segurança/privacidade).  
**Referência de código:** `main` (HEAD após `git pull`, commit `1ad7cb8`).  
**Método:** inspeção estática, execução da suíte automatizada em ambiente isolado (PHP 8.5.12 + PostgreSQL 16), lint e revisão de superfícies de risco.

---

## 1. Resumo executivo

- A base técnica está estável: **187 testes, 1160 assertions, 100% aprovados** em ambiente local reproduzível.
- Lint PHP (`php -l`) sem erros em `app/` e `tests/`.
- Nenhum segredo hardcoded; credenciais via config/env e arquivo externo ao repositório.
- Superfícies de entrada (webhooks WhatsApp/pagamento, ops) usam HMAC/`hash_equals` e validação de payload.
- O posicionamento atualizado (assistente de investimentos como produto principal; educação/tira-dúvidas/simulador como complementares) **não exige alteração estrutural**: os domínios principais (aporte, carteira, relatórios, análise, market data) já existem; os complementares dependem da skill FEL-39.

**Veredito:** apto para continuar desenvolvimento paralelo (FEL-31/32/37/39/42/43), sem bloqueio técnico interno. Bloqueios externos permanecem (host, domínio, credenciais IA/WhatsApp, gates regulatórios).

---

## 2. QA — Testes e cobertura

| Item | Resultado |
|---|---|
| Suíte PHPUnit (Unit + Feature) | 187 testes / 1160 assertions |
| Status | 100% aprovado |
| Tempo | ~34 s |
| Memória | 158,5 MB (com `memory_limit=512M`) |
| Lint PHP | sem erros em `app/` e `tests/` |

Observação: a suíte consome ~158 MB; em ambientes com limite padrão (128 MB) ocorre falha em `tests/Support/PngInspector.php`. Recomenda-se documentar/elevar `memory_limit` no CI ou otimizar o inspector. Não é falha funcional.

---

## 3. Security — Segurança e privacidade

### 3.1 Autenticação e autorização

- Painel do proprietário: sessão com token hasheado (SHA-256), MFA obrigatório, expiração e revogação (`EnsurePanelAdmin`, `EnsureAdminMfa`).
- API administrativa: Bearer + MFA; conta desativada bloqueia acesso.
- Endpoints ops: protegidos por `X-Ops-Token` com `hash_equals`; retornam 404 se token não configurado (não revelam existência).
- Webhooks: assinatura HMAC SHA-256 verificada com `hash_equals` (WhatsApp e pagamento).

### 3.2 Injeção e XSS

- Nenhum uso de `DB::raw`/`whereRaw`/`orderByRaw`/`selectRaw` em `app/`.
- Nenhum uso de saída não escapada (`{!! !!}`) em `resources/` ou `app/`.
- Mass assignment via `fillable` explícito em todos os modelos.

### 3.3 Segredos e logs

- Nenhum segredo hardcoded em `app/` ou `config/`.
- `RedactingProcessor` remove senhas, tokens, e-mails, telefones e IPs dos logs.
- Bootstrap local exige arquivo externo (`/tmp/opencode/...`) com modo 600; nenhum `.env` no repositório.

### 3.4 Pontos de atenção (não bloqueantes)

- `PaymentWebhookAuthenticator::verify` não exige prefixo `sha256=` na assinatura (apenas compara). Funcional, mas menos estrito que o autenticador WhatsApp. Recomenda-se padronizar a validação de formato.
- Webhook de pagamento aceita `provider_ref` arbitrário e busca por ele; se o segredo for fraco, risco de enumeração. Manter segredo forte e rate limit no gateway.
- `memory_limit` padrão insuficiente para a suíte; documentar requisito.

---

## 4. CTO — Arquitetura e qualidade

### 4.1 Estrutura

- Monólito modular Laravel 12, PHP 8.3, PostgreSQL 16.
- Domínios coesos em `app/Domain/*` (AdminAuth, Billing, ClientCRM, MarketData, Conversation, Portfolio, etc.).
- Rotas administrativas agrupadas por middleware e validação UUID.
- Compliance gates documentados (`docs/compliance/mapa-gates.md`), com `personalized_recommendations_enabled` condicionado a C01–C04.

### 4.2 Alinhamento com o novo escopo (FEL-37/FEL-39/FEL-43)

| Funcionalidade | Classificação | Estado no código |
|---|---|---|
| Assistente de investimentos | Principal | Base em `Conversation` + `Explanation` + `ProposalExplainer` |
| Planejamento de aportes | Principal | `Aporte`, `Allocation`, `Portfolio` |
| Pesquisa de mercado | Principal | `MarketData` (BCB, Tesouro, CVM, Focus) |
| Acompanhamento de carteira | Principal | `Portfolio`, `PortfolioEvent`, `Report` |
| Análise de ativos | Principal | `Instrument`, `MarketQuote`, `Allocation` |
| Relatórios em PDF/PNG | Principal | `Report`, `ReportController` |
| Tira-dúvidas financeiro | Complementar | Parcial via LLM; skill dedicada pendente (FEL-39) |
| Educação financeira | Complementar | Não implementada como módulo; depende de FEL-39 |
| Simulador financeiro | Complementar | Não implementado; citado apenas em docs de piloto |

Conclusão: o código já sustenta o produto principal. Os complementares devem ser desenvolvidos como capacidades da skill, sem alterar o núcleo.

### 4.3 Riscos técnicos identificados

- **Memória de teste**: `PngInspector` excede 128 MB; elevar limite ou revisar implementação.
- **Dependências externas**: fontes de mercado (BCB, CVM, Tesouro) com anomalias temporais já tratadas em `fix/market-data-homologation`; manter homologação Artisan/PostgreSQL (FEL-31).
- **Gates regulatórios**: recomendação personalizada permanece desligada até C01–C04; código respeita isso via `AdvisoryAuthorization`/`SuitabilityPolicy`. Não alterar sem aprovação.
- **Dois números WhatsApp**: separação entre bot e comercial mantida; não automatizar o número comercial.

---

## 5. Recomendações priorizadas

1. **FEL-31 (Data Hub)**: concluir homologação Artisan/PostgreSQL das fontes, com evidências SQL de qualidade/freshness.
2. **FEL-32 (Infra)**: provisionar host de piloto e validar backup/restore real.
3. **FEL-37 (SPA/landing)**: criar página pública com o novo posicionamento (copy fornecido), sem prometer rentabilidade nem funcionalidades não homologadas.
4. **FEL-39 (Skill)**: implementar tira-dúvidas, educação e simulador como complementos, com RAG restrito a material aprovado.
5. **QA**: elevar `memory_limit` no CI ou otimizar `PngInspector`.
6. **Security**: padronizar validação de formato de assinatura no webhook de pagamento.

---

## 6. Evidências

- Comando: `vendor/bin/phpunit` → 187 testes, 1160 assertions, OK.
- Comando: `php -l` em todos os arquivos de `app/` e `tests/` → sem erros.
- Ambiente: PHP 8.5.12 (conda) + PostgreSQL 16.10 local (socket/TCP 5432), banco `aporteai_testing`.
- Git: branch `main`, HEAD `1ad7cb8`, working tree limpo (exceto este relatório).

---

## 7. Limitações

- Auditoria estática + suíte automatizada; não inclui pentest dinâmico nem revisão de infraestrutura de produção (inexistente).
- Gates C01–C07 permanecem abertos e não foram alterados por esta auditoria.
- Nenhuma alteração de código realizada nesta rodada (apenas este relatório).
