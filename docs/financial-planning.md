# Planejamento financeiro — AporteAI (FEL-42)

**Classificação:** apoio ao produto (CFO/Financial Controller).  
**Status:** planejamento inicial — sem alteração de código.

## 1. Modelo de receita

- Produto único: R$ 29,90/mês ou 12 × R$ 19,90 (R$ 238,80/ano).
- Mesmas funcionalidades em ambas as modalidades (RB-025).
- Valores em centavos (inteiros), cobrança recorrente.

## 2. Custos estimados (piloto)

| Item | Estimativa mensal |
|---|---|
| Infraestrutura (host, banco, TLS) | R$ 120–200 |
| IA (LLM, 20 chamadas/h, 20k tokens/h) | R$ 30–80 |
| WhatsApp Cloud API (mensagens template) | R$ 20–60 |
| Domínio e DNS | R$ 10–20 |
| Backups e observabilidade | R$ 10–20 |
| **Total** | **R$ 190–380** |

## 3. Ponto de equilíbrio

- Receita por assinante: R$ 29,90/mês.
- Break-even: ~7 a 13 assinantes ativos (considerando custos acima).
- Meta inicial de piloto: 10–20 assinantes fictícios (sem cobrança real).

## 4. Métricas a acompanhar

- MRR (receita recorrente mensal).
- Churn (cancelamentos / base ativa).
- CAC (custo de aquisição por cliente).
- LTV (valor do ciclo de vida).
- Margem bruta (receita − custos variáveis).
- Taxa de conversão (prospecto → assinante).
- Taxa de ativação (assinante → perfil completo).
- Taxa de retenção (acesso ativo após 30/60/90 dias).

## 5. Controles financeiros

- Cobrança e acesso separados (`status` vs. `access_status`).
- Webhooks idempotentes por `external_id`.
- `processing` nunca tratado como quitação.
- Atraso de parcela anual não cancela contrato automaticamente.
- Direitos do titular preservados em bloqueio (RB-029, RB-030).

## 6. Riscos financeiros

- Custo de IA subestimado (modelo/tokens).
- Gateway de pagamento não homologado (ADR-004).
- Renovação anual parcelada não validada.
- Redistribuição de dados não autorizada (C07/ADR-003).

## 7. Próximos passos

- Validar custo real de IA em piloto (FEL-30).
- Conciliar custo configurado (500 centavos/dia) com tarifa real.
- Definir orçamento de infraestrutura com proprietário.
- Criar dashboard de métricas financeiras no painel (já existe `/admin/metrics`).
