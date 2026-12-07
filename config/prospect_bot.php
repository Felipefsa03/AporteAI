<?php

declare(strict_types=1);

/*
 * Bot de prospecto: conversa com o público que inicia contato no WhatsApp.
 * Ver docs/product/prospectos-conversa-bot.md.
 *
 * TRAVAS (não negociáveis):
 *  - NENHUMA resposta pode conter recomendação, projeção de rendimento, opinião
 *    de investimento ou qualquer conteúdo de consultoria (CVM / gate C03). Só
 *    informação institucional e comercial.
 *  - O bot só responde dentro da janela de serviço de 24h aberta pelo próprio
 *    prospecto (inbound). Nunca contato proativo (RB-023).
 *
 * As respostas abaixo são DRAFT e estão pendentes de aprovação do proprietário /
 * revisão de compliance (§9.2 do plano). A flag `enabled` é `false` por padrão: o
 * bot de prospecto não atua até ser explicitamente ligado.
 */
return [
    'enabled' => env('PROSPECT_BOT_ENABLED', false),

    // O bot só conversa com quem já tem número cadastrado (prospecto registrado
    // pelo proprietário). Número desconhecido não recebe resposta nem é persistido.

    // Dias sem contato até arquivar o prospecto (§9.3 — a confirmar).
    'archive_after_days' => (int) env('PROSPECT_BOT_ARCHIVE_AFTER_DAYS', 30),

    /*
     * LLM institucional do bot de prospecto (Fase 3). Requer também llm.enabled
     * (provedor configurado). Quando indisponível ou em falha, cai no catálogo.
     * O prompt é institucional: explica produto/planos, nunca recomenda (gate C03).
     */
    'llm_enabled' => env('PROSPECT_BOT_LLM_ENABLED', false),

    'ai_prompt' => <<<'TXT'
        Você é o assistente institucional do AporteAI no WhatsApp, falando com um interessado que ainda não é cliente.
        Regras obrigatórias: nunca dê recomendação, opinião, projeção ou promessa de rendimento; apenas explique o serviço e os planos. Não invente números nem dados fora dos fatos abaixo.
        Fatos permitidos:
        - O AporteAI é um serviço de acompanhamento financeiro assistido por IA, com revisão humana, entregue pelo WhatsApp.
        - Planos: R$ 29,90 por mês, ou 12 parcelas de R$ 19,90 no plano anual (R$ 238,80 por ano), com as mesmas funcionalidades.
        - Para contratar ou falar com uma pessoa, use o número comercial {commercial}.
        TXT,

    /*
     * Classificação por palavra-chave (sem LLM na Fase 1). A ordem importa:
     * a primeira intenção cuja palavra-chave casar com o texto vence.
     */
    'intents' => [
        'opt_out' => ['STOP', 'SAIR', 'CANCELAR', 'NAO QUERO', 'PARE'],
        'human' => ['ATENDENTE', 'HUMANO', 'ATENDIMENTO', 'FALAR COM ALGUEM'],
        'subscribe' => ['ASSINAR', 'QUERO ASSINAR', 'CONTRATAR', 'QUERO COMPRAR'],
        'pricing' => ['PRECO', 'PREÇO', 'VALOR', 'QUANTO CUSTA', 'PLANO', 'MENSALIDADE'],
        'what_is' => ['O QUE E', 'O QUE É', 'COMO FUNCIONA', 'QUE E ISSO'],
        'greeting' => ['OI', 'OLA', 'OLÁ', 'BOM DIA', 'BOA TARDE', 'BOA NOITE', 'EAE', 'E AI'],
    ],

    /*
     * Catálogo de respostas DRAFT. Texto institucional, sem consultoria.
     * {commercial} é substituído pelo número comercial humano.
     *  {commercial}  =  +15416221559
     
     */
    'replies' => [
        'greeting' => 'Olá! Aqui é o assistente do AporteAI. Posso te explicar como o serviço funciona e os planos. Sobre o que você quer saber?',
        'what_is' => 'O AporteAI é um serviço de acompanhamento financeiro assistido por IA, com revisão humana, entregue pelo WhatsApp. Aqui eu só explico o serviço e os planos. Quer saber sobre os planos?',
        'pricing' => 'Temos um único produto: R$ 29,90/mês, ou 12× R$ 19,90 no plano anual (R$ 238,80/ano), com as mesmas funcionalidades. Posso te encaminhar para fechar?',
        'subscribe' => 'Que bom! A contratação é feita com nossa equipe. Chame no número comercial: {commercial}.',
        'human' => 'Claro. Fale com nossa equipe no número comercial: {commercial}.',
        'opt_out' => '', // silêncio: opt-out registrado, sem resposta.
        'fallback' => 'Posso te explicar o que é o AporteAI, os planos e como contratar. Para falar com uma pessoa, envie ATENDENTE.',
    ],
];
