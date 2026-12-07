# Prospectos como ponte de conversa — bot público no WhatsApp

Planejamento, 06/12/2026. Base: branch `claude/prospectos-aportai-planning`, main em `5456cf1`.
Status: **proposta** (aguarda decisão do proprietário e gates de compliance).

---

## 1. Objetivo

Hoje o bot do AporteAI só conversa com `Investor` já cadastrado e com assinatura ativa.
Quem não é cliente (o **público**) que mandar mensagem para o número do bot cai no vazio:
em `WebhookProcessor::ingest()` a mensagem é apenas armazenada (`status: stored`) e
**nenhuma resposta é gerada** quando `investorForPhone()` retorna `null`.

O objetivo deste trabalho é usar o estágio de **prospecto** (o funil
`draft → qualified → proposal → closed → archived` que já existe em
`Investor.lifecycle_status`) como **ponte**: quando um desconhecido inicia conversa
no WhatsApp, o bot passa a conversar com ele — apresenta o produto, tira dúvidas,
qualifica o interesse e prepara o terreno para a venda — **sem nunca dar
recomendação financeira** e **sem violar as travas de compliance do PRD**.

A venda continua sendo fechada manualmente pelo proprietário (RB-022). O bot de
prospecto é um **assistente de pré-venda informativo e qualificador**, não um
consultor e não um vendedor autônomo.

---

## 2. As três travas que moldam todo o design

Este é um projeto regulado. Qualquer desenho do bot de prospectos tem que caber
dentro de três restrições — elas não são negociáveis e definem o que o bot pode dizer.

### 2.1 CVM / suitability (gate C03, RB-010/RB-011/RB-017)

O LLM nunca decide alocação, não consulta preço ao vivo e só explica uma proposta
determinística já calculada. Para um prospecto **não existe proposta** — ele não tem
contrato, perfil de suitability nem carteira. Logo:

> **O bot de prospecto NÃO pode gerar recomendação, opinião de investimento,
> projeção de rendimento ou qualquer conteúdo que configure consultoria.**

O que ele **pode** fazer: explicar o que é o AporteAI, como funciona o serviço,
preço, o que o cliente recebe, responder dúvidas institucionais e coletar o
interesse. Isso é informação comercial, não consultoria — fica fora do perímetro CVM.

Consequência técnica: o bot de prospecto **não** usa o `ConversationOrchestrator`
(que é gated por billing e vinculado a proposta). Ele usa um handler próprio e, se
usar LLM, é um LLM **de FAQ/institucional** com RAG restrito a documentos de
marketing aprovados e validação de saída que **rejeita qualquer linguagem de
recomendação**. A opção mais segura para o MVP é começar **sem LLM**, com respostas
de roteiro aprovado (scripted), e só depois habilitar LLM institucional atrás de flag.

### 2.2 WhatsApp — a janela de serviço de 24h é o que torna isto legal

A regra de opt-in do PRD (RB-023, `OptInPolicy`) existe para **contato proativo**:
o bot não pode *iniciar* conversa com quem não deu opt-in. Mas a conversa de
prospecto é **iniciada pelo usuário** — ele manda a primeira mensagem.

Pela Cloud API, quando o usuário inicia, abre-se uma **janela de serviço de 24h**
(`whatsapp.delivery.window_hours` já é 24) na qual o negócio pode responder com
**mensagem livre, sem template aprovado**. É exatamente esse mecanismo que
sustenta o bot de prospecto sem ferir a trava de opt-in:

- Prospecto manda mensagem → janela de 24h aberta → bot responde livre. ✅ Legal.
- Janela expira sem nova mensagem do prospecto → bot **não** pode reabrir sozinho.
  Só com template aprovado, que para prospecto **não** temos (nem queremos, no MVP).

Ou seja: **o bot de prospecto só fala dentro da janela de 24h aberta pelo próprio
prospecto. Nunca persegue, nunca reengaja proativamente.** Isso respeita RB-023 e
RB-021 (sem portal, sem login, só o WhatsApp do bot).

### 2.3 LGPD (gate C05)

Guardar telefone + conteúdo de quem nunca foi cliente precisa de base legal e trilha.
Base: a pessoa iniciou contato buscando informação comercial (interesse legítimo /
diligência pré-contratual). Requisitos herdados do que já existe para investor:

- Conteúdo da mensagem **não** é gravado em claro — hoje já se grava
  `sha256:<hash>` em `encrypted_content`. Mantém-se igual para prospecto.
- Todo prospecto gera `audit_events` com `trace_id` (como `investor.created`).
- Opt-out (`STOP`/`SAIR`/`CANCELAR`) e "apagar meus dados" têm que funcionar para
  prospecto também, não só para cliente — hoje o opt-out exige `$investor !== null`
  (WebhookProcessor:148). Isso precisa ser estendido.
- Retenção: prospecto parado por N dias → `archived` e elegível a expurgo.

---

## 3. Decisões de produto propostas

| Tema | Decisão proposta | Trava relacionada |
|---|---|---|
| Quem o bot atende | `Investor` ativo (fluxo atual) **+** prospecto que inicia conversa | 2.2 |
| O que o bot de prospecto faz | Informa produto, responde FAQ, qualifica, encaminha p/ humano | 2.1 |
| O que ele **não** faz | Recomendação, projeção, venda autônoma, contato proativo | 2.1, 2.2 |
| LLM no bot de prospecto | **Fase 1: desligado** (roteiro aprovado). Fase 3: LLM institucional atrás de flag | 2.1 |
| Identidade do prospecto | Telefone E.164 (mesma chave do investor); vira `Investor` em `draft` ou entidade `Prospect` dedicada (ver §4) | 2.3 |
| Conversão | Bot marca `qualified`; proprietário fecha a venda manualmente no painel | RB-022 |
| Reengajamento | Nenhum fora da janela de 24h | 2.2 |
| Feature flag | `whatsapp.prospect_bot.enabled` (default `false`) | trunk-based |

### Funil e os gatilhos

```
(mensagem do público)
        │
        ▼
     draft ──────► qualified ──────► proposal ──────► closed ──────► (ativação PRD)
   bot criou     bot qualificou   proprietário       proprietário    sold → pending_payment → ...
   o contato     (interesse +      enviou proposta    fechou venda
                 dados mínimos)    comercial manual   (manual)
        │
        └────► archived  (opt-out, parado por N dias, ou desinteresse)
```

O bot só move automaticamente `draft → qualified`. De `qualified` em diante é o
proprietário no painel. `closed` é o ponto de costura com o ciclo de ativação do
PRD (§5).

---

## 4. Modelo de dados — duas opções

O ponto onde a decisão de arquitetura mais pesa.

### Opção A — Reusar `Investor` com `lifecycle_status='draft'`

O prospecto é um `Investor` com status de funil e campos opcionais vazios.
- **Prós:** zero tabela nova; `closed → ativação` é só mudar status; o funil já existe.
- **Contras:** `InvestorRegistry::normalize()` hoje **exige** `full_name` (3–120),
  `email` válido e `phone` E.164. Um prospecto que mandou "oi" não tem nome nem email.
  Misturar lead cru com cliente na mesma tabela suja consultas e métricas, e amplia a
  superfície LGPD (todo lead vira "investidor").

### Opção B — Tabela `prospects` dedicada, promovida a `Investor` no `closed` (recomendada)

Entidade enxuta para o lead cru; quando o proprietário fecha, promove-se a `Investor`.

```
prospects
  id (uuid, pk)
  phone_e164        (unique)         -- chave natural, igual ao investor
  display_name      (nullable)       -- nome do perfil WhatsApp, se vier
  funnel_status     (draft|qualified|disqualified|archived)
  interest_note     (nullable, hash ou texto curto não-sensível)
  source            (whatsapp_inbound | ...)
  first_contact_at / last_contact_at
  converted_investor_id (nullable fk) -- preenchido na promoção
  opted_out_at      (nullable)
  timestamps + softDeletes
```

- **Prós:** separa claramente lead de cliente; métricas de prospecção limpas;
  `WhatsAppConversation` passa a referenciar `prospect_id` (resolve o bug do
  `firstOrCreate` que hoje agruparia todos os prospectos numa conversa só);
  superfície LGPD isolada e com retenção própria.
- **Contras:** uma migração + model + promoção explícita no `closed`.

**Recomendação: Opção B.** O custo extra é pequeno e evita contaminar o core de
investidor (que passou por 7 gates). A promoção na conversão reaproveita o
`InvestorRegistry::create()` que já existe.

### Ajuste em `whatsapp_conversations`

Adicionar `prospect_id` (nullable, fk) ao lado de `investor_id`. A conversa é de
um **ou** do outro. O `firstOrCreate` passa a chavear por `prospect_id` quando não
há investor — corrigindo o colapso de todos os prospectos numa conversa única.

---

## 5. Arquitetura de roteamento

O ponto de entrada é `WebhookProcessor::ingest()`. Hoje:

```
investor = investorForPhone(from)
... grava mensagem ...
if (!$queueReply || $investor === null) return ['status' => 'stored'];   // <-- público morre aqui
reply = orchestrator->handle(investor, ...)                               // só para cliente
```

Proposta — introduzir uma bifurcação **antes** do `return stored`:

```mermaid
flowchart TD
  IN[Webhook mensagem inbound] --> AUTH[Autentica + deduplica]
  AUTH --> RESOLVE{investorForPhone?}
  RESOLVE -- investor encontrado --> INV[Fluxo atual: BillingGate + Orchestrator + Journey]
  RESOLVE -- nao encontrado --> FLAG{prospect_bot.enabled?}
  FLAG -- off --> STORE[stored, sem resposta - comportamento atual]
  FLAG -- on --> PROS[ProspectConversationHandler]
  PROS --> OPTOUT{opt-out / apagar dados?}
  OPTOUT -- sim --> SUPPRESS[registra opt-out, nao responde]
  OPTOUT -- nao --> SCRIPT[resposta de roteiro aprovado]
  SCRIPT --> QUAL[atualiza funnel_status draft->qualified]
  QUAL --> OUT[outbound.queueText dentro da janela 24h]
```

O `ProspectConversationHandler` é o novo componente, **isolado** do
`ConversationOrchestrator` (que é consultivo/gated). Responsabilidades:

1. `firstOrCreateProspect(phone, profileName)`.
2. Classificar a mensagem por palavra-chave / intenção simples (sem LLM na Fase 1):
   saudação, "quanto custa", "o que é", "quero assinar", "falar com humano", opt-out.
3. Responder a partir de um **catálogo de respostas aprovado** (config/arquivo
   versionado, sem conteúdo de recomendação).
4. Promover `draft → qualified` quando houver sinal de interesse mínimo.
5. "quero assinar" / "falar com humano" → `HumanHandoff` (encaminha para o número
   comercial humano — reaproveita o que já existe).
6. Opt-out / apagar dados → registra e silencia.

`outbound.queueText()` já cuida de janela, retries e filas — reaproveitado.

---

## 6. Fases de implementação

### Fase 1 — Ponte mínima, sem LLM

Objetivo: público que manda mensagem vira prospecto auditável e recebe resposta de
roteiro, tudo atrás de flag. Nenhum risco CVM (sem LLM, sem recomendação).

**Descoberta durante a implementação — o caminho de envio é gated.**
`WhatsAppOutboundService::queueText()` exige `Investor`, e `deliver()` marca como
`blocked`/`recipient_unknown` qualquer outbox sem `investor_id`. O `blockReason()`
de saída usa o `BillingGate`. Ou seja, **fazer o bot efetivamente responder ao
prospecto exige editar o caminho de saída já validado pelo gate C06** — é a parte
mais sensível de compliance. Por isso a Fase 1 foi dividida:

**Fase 1a — Fundação aditiva (implementada nesta sessão, sem tocar código gated):**
- Migração `prospects` + `prospect_id` (nullable) em `whatsapp_conversations` e
  `whatsapp_outbox_messages`.
- Model `Prospect` + `ProspectRegistry` (firstOrCreate/qualify/optOut/archive + auditoria).
- `config/prospect_bot.php` (flag `enabled` default `false` + catálogo de respostas
  **DRAFT**, pendente de aprovação — §9.2).
- `ProspectConversationHandler` (lógica pura: classifica intenção → resposta + ação de funil).
- Bifurcação em `WebhookProcessor::ingest()` atrás de `whatsapp.prospect_bot.enabled`:
  cria/qualifica o prospecto, audita e **devolve** a resposta decidida.
- Opt-out estendido para funcionar sem `Investor` (por telefone).
- Testes unitários do handler (sem DB) + Feature do fluxo de ingestão.

**Fase 1b — Envio ao público (implementada; requer revisão humana C06 antes de ligar):**
estende o caminho de saída de forma aditiva:
- `WhatsAppOutboundService::queueProspectText()` cria outbox com `prospect_id` e
  `investor_id=null`, destinatário = telefone do prospecto.
- `deliver()` passou a resolver investidor **ou** prospecto; `send()` já lia o
  destinatário do próprio outbox (não usava o `Investor`), então a mudança é mínima.
- `prospectBlockReason()`: só texto, só dentro da janela de 24h aberta pelo inbound,
  opt-out prevalece — **sem** `BillingGate` e **sem** opt-in proativo.
- `WebhookProcessor::ingestProspect()` enfileira a resposta decidida (`sent: true`).

Descoberta que simplificou o refactor: o `send()` recebia `Investor` mas não o usava
(lê `to_number_e164`/`bot_phone_number_id` do outbox); e o `BillingGate` não estava no
caminho de saída, só no orquestrador consultivo. O comportamento de saída do investidor
ficou inalterado (suíte completa verde).

**Pendente mesmo com o código pronto:** a flag segue default-off; ligar em produção
exige (a) revisão humana do caminho gated C06 via PR e (b) o catálogo de respostas
aprovado (§9.2). Hoje o catálogo em `config/prospect_bot.php` é DRAFT.

### Fase 2 — Painel de prospectos

- Tela no painel do proprietário: lista de prospectos, funil, filtro por status,
  "promover para investidor" (costura com `InvestorRegistry::create` → ciclo PRD §5).
- Métricas: conversão por etapa, tempo em estágio, prospectos parados, origem.

### Fase 3 — LLM institucional (atrás de flag, pós-compliance)

- Gateway LLM **separado** do consultivo, com RAG restrito a material de marketing
  aprovado e `LlmOutputValidator` que **rejeita linguagem de recomendação**.
- Orçamento/circuit breaker próprios (reusa infraestrutura de `Conversation`).
- Só liga depois de aprovação metodológica/jurídica (análogo a C03/C04).

---

## 7. Impacto nos gates de compliance

| Gate | Impacto | Ação |
|---|---|---|
| C03 Suitability | Bot de prospecto **não** recomenda; precisa de validação de que o roteiro/LLM não configura consultoria | Revisão do catálogo de respostas; LLM só na Fase 3 com aprovação |
| C05 LGPD | Nova categoria de titular (prospecto) | Base legal documentada, opt-out, retenção, expurgo |
| C06 WhatsApp | Conversa com não-cliente | Confinado à janela de 24h iniciada pelo usuário; sem template proativo |
| GO | Muda escopo do produto (bot fala com público) | Decisão explícita do proprietário antes da Fase 3 |

---

## 8. Riscos e mitigações

- **Risco:** roteiro/LLM escorregar para recomendação. **Mitigação:** Fase 1 sem LLM;
  validação de saída que rejeita termos de recomendação; catálogo revisado.
- **Risco:** spam/abuso inflando `prospects`. **Mitigação:** rate limit por telefone,
  dedupe já existente, `archived` automático.
- **Risco:** reengajar fora da janela (ilegal). **Mitigação:** handler nunca agenda
  outbound proativo; só responde a inbound.
- **Risco:** confundir métricas de cliente com lead. **Mitigação:** Opção B (tabela
  separada).

---

## 8b. Estado da implementação (06/12/2026)

Fases 1a + 1b + 2 decisões de produto implementadas, atrás de `PROSPECT_BOT_ENABLED`
(default off). Suíte completa: **177 testes / 1126 assertions, verde** (baseline 165/1053).

Decisões do proprietário já incorporadas:
- **Só conversa com número cadastrado** — o bot não cria prospecto automaticamente.
  `ProspectRegistry::register()` é a entrada explícita (proprietário); o bot usa
  `findByPhone()` e, para número desconhecido ou que fez opt-out, não responde nem
  persiste (volta ao comportamento legado). Reforça C05/C06.
- **Fase 3 (LLM institucional) implementada** — `ProspectAiResponder` usa o
  `LlmGateway` guardado (circuit breaker, orçamento, validação de saída) com prompt
  institucional (`prospect_bot.ai_prompt`) que proíbe recomendação. Qualquer falha ou
  provedor desligado cai no catálogo de roteiro. Flag `PROSPECT_BOT_LLM_ENABLED`
  (default off) + `LLM_ENABLED`. Handoff (subscribe/human) e opt-out permanecem
  determinísticos (sem LLM).

Arquivos: migrações `prospects`/`prospect_id`, `Prospect`, `ProspectRegistry`
(`register`/`findByPhone`/`touch`/`qualify`/`optOut`), `ProspectConversationHandler`,
`ProspectAiResponder`, `config/prospect_bot.php`, bifurcação em `WebhookProcessor` e
saída `queueProspectText`/`prospectBlockReason`.
Testes: `tests/Unit/ProspectConversationHandlerTest.php`,
`tests/Feature/ProspectConversationTest.php`.

> **Nota de reconciliação:** este trabalho está na branch
> `claude/interesting-engelbart-16c075`. Em paralelo, a branch
> `claude/prospectos-aportai-planning` evoluiu o bot com conversa por **botões
> nativos** (`compose()`, `menus`, `queueProspectInteractive`, overview via
> `ProspectOverviewImage`). As duas precisam ser mescladas: os itens "só cadastrado"
> e "LLM" daqui aplicam-se sobre o `compose()` de lá (ver guia de port abaixo).

Falta para produção: revisão humana do PR (gate C06), catálogo de respostas aprovado
(§9.2) e as demais decisões abaixo.

## 8c. Guia de port para a branch de botões

Para levar os itens 2 e 3 ao desenho `compose()`:
1. **Só cadastrado (item 2):** em `WebhookProcessor::ingestProspect`, trocar
   `firstOrCreateByPhone()` por `findByPhone()` e, se `null` ou `opted_out_at != null`,
   `return ['status' => 'stored']` antes de criar conversa/mensagem; depois
   `touch()`. Manter `register()` como entrada do proprietário.
2. **LLM (item 3):** `compose()` devolve `body` (roteiro). Passar esse `body` por
   `ProspectAiResponder::reply($inbound, $compose['body'])` quando
   `kind === 'text'`/`'interactive'` e a intenção não for handoff/opt-out; usar o
   resultado como legenda/corpo. Botões/overview continuam determinísticos.

## 9. Pendências de decisão (proprietário)

1. ~~Opção A vs B de modelo de dados~~ → **B** (tabela `prospects`).
2. Catálogo inicial de respostas do bot (texto aprovado) — em andamento na outra branch.
3. N de dias para arquivar prospecto parado (`PROSPECT_BOT_ARCHIVE_AFTER_DAYS`, default 30).
4. ~~Autorizar Fase 3~~ → **implementada** (questão jurídica dispensada por decisão do proprietário, 06/12/2026); permanece atrás de flag.
