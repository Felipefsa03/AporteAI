# Arquitetura da skill AporteAI (FEL-39)

**Classificação:** complementar (tira-dúvidas, educação financeira, simulador).  
**Status:** arquitetura inicial — sem implementação de comportamento.

## 0. Metodologia do produto principal (obrigatória)

A skill complementar não substitui nem contorna o produto principal. Toda intenção de aporte passa pela Fase 1 obrigatória (suitability, termos, objetivos). A Fase 2 só ocorre com estrutura autorizada, contrato válido, perfil compatível, dados de mercado atualizados e validação de compliance. Caso contrário: no_recommendation, atualização de perfil ou revisão humana — nunca recomendação de instrumento específico.

O resultado é PROPOSTA; a carteira REALIZADA só muda com operação confirmada pelo investidor. Recomendação personalizada permanece desligada até os gates C01–C04 aprovados.

## 1. Objetivo

A skill é um conjunto de capacidades complementares dentro do mesmo produto (mesmo número de WhatsApp e mesma assinatura), condicionadas ao enquadramento regulatório aplicável. Ela não altera o núcleo do assistente de investimentos nem habilita recomendação personalizada.

## 2. Capacidades

| Capacidade | Descrição | Dependências |
|---|---|---|
| Tira-dúvidas financeiro | Responder perguntas sobre investimentos, riscos, liquidez e horizontes. | LLM com RAG restrito a material aprovado; guardrails de saída. |
| Educação financeira | Desenvolver o conhecimento do investidor (conceitos, glossário, cenários). | Conteúdo versionado e aprovado; sem personalização. |
| Simulador financeiro | Simular cenários e estratégias (aportes, prazos, taxas). | Dados de mercado válidos; cálculo determinístico; sem execução. |

## 3. Guardrails (compliance)

- Recomendação personalizada permanece desligada até C01–C04 aprovados.
- LLM apenas explica o que o motor validou (ProposalExplainer); nunca inventa valores.
- RAG restrito a material de marketing/educacional aprovado (ADR-003/C07).
- Saída validada por `LlmOutputValidator`; rejeição não gera recomendação.
- Nenhuma ordem executada pela IA (RB-011, RB-017).

## 4. Integração com o núcleo

- Entrada: mensagens do investidor via webhook WhatsApp.
- Roteamento: `ConversationOrchestrator` decide entre fluxo de aporte (principal) e skill (complementar).
- Contexto: dados de mercado (`MarketData`), carteira (`Portfolio`) e perfil (`SuitabilityPolicy`) fornecem fatos; skill não os altera.
- Saída: texto explicativo + links para relatórios existentes.

## 5. Componentes propostos

- `SkillRouter`: classifica a intenção (pergunta educacional vs. aporte).
- `KnowledgeBase`: RAG sobre material aprovado (versão, hash, origem).
- `Simulator`: cálculo determinístico de cenários (sem estado persistente de investimento).
- `OutputGuard`: validação de saída (sem promessa de rentabilidade, sem recomendação não autorizada).

## 6. Feature flags

- `SKILL_ENABLED` (default false).
- `SKILL_EDUCATION_ENABLED`, `SKILL_SIMULATOR_ENABLED` (default false).
- `SKILL_RAG_APPROVED_ONLY` (default true).

## 7. Próximos passos

- Implementar `SkillRouter` e `OutputGuard` com testes unitários.
- Versionar material educacional em repositório governado (Design governance).
- Homologar com dados fictícios antes de ativar para piloto.
