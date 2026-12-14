<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AporteAI — Seu assistente de investimentos</title>
    <meta name="description" content="Mais tempo para viver. Mais inteligência para investir. Informações, análises e ferramentas para entender melhor seus investimentos, diretamente no WhatsApp.">
    <link rel="icon" href="{{ asset('favicon.png') }}" type="image/png">
    <style>
        :root {
            --bg: #021710;
            --surface: #06271d;
            --surface-raised: #0a3226;
            --ink: #eafff2;
            --muted: #9cc8b3;
            --accent: #00d36a;
            --accent-strong: #01fb5b;
            --line: #124632;
            --warn: #ffd166;
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--ink); font: 16px/1.6 system-ui, -apple-system, "Segoe UI", sans-serif; }
        a { color: var(--accent); text-decoration: none; }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 24px 18px 64px; }
        header.top { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid var(--line); margin-bottom: 48px; }
        .brand { font-weight: 700; letter-spacing: .02em; font-size: 20px; display: flex; align-items: center; gap: 8px; }
        .brand span { color: var(--accent); }
        .hero { display: grid; gap: 24px; align-items: center; }
        .hero h1 { font-size: clamp(32px, 5vw, 52px); line-height: 1.1; margin: 0; }
        .hero .lead { font-size: 20px; color: var(--muted); margin: 0; }
        .hero .cta { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 8px; }
        .btn { display: inline-block; padding: 12px 20px; border-radius: 10px; border: 1px solid var(--line); background: var(--surface); color: var(--ink); font-weight: 600; }
        .btn.primary { background: var(--accent); color: #021a12; border-color: var(--accent); }
        .btn:hover { border-color: var(--accent); }
        .demo { background: var(--surface); border: 1px solid var(--line); border-radius: 16px; padding: 24px; margin-top: 32px; }
        .demo h2 { margin: 0 0 16px; font-size: 18px; color: var(--muted); font-weight: 600; }
        .bubble { max-width: 80%; padding: 12px 16px; border-radius: 14px; margin-bottom: 12px; font-size: 15px; }
        .bubble.user { background: var(--surface-raised); margin-left: auto; }
        .bubble.bot { background: var(--bg); border: 1px solid var(--line); }
        .features { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); margin-top: 48px; }
        .card { background: var(--surface); border: 1px solid var(--line); border-radius: 12px; padding: 20px; }
        .card h3 { margin: 0 0 8px; font-size: 16px; }
        .card p { margin: 0; color: var(--muted); font-size: 14px; }
        .tag { display: inline-block; margin-top: 8px; padding: 2px 8px; border: 1px solid var(--line); border-radius: 999px; font-size: 12px; color: var(--muted); }
        footer { margin-top: 64px; padding-top: 16px; border-top: 1px solid var(--line); color: var(--muted); font-size: 13px; }
        @media (max-width: 640px) { .bubble { max-width: 100%; } }
    
        @keyframes fadeInUp { from { opacity:0; transform: translateY(12px);} to { opacity:1; transform: translateY(0);} }
        .hero, .demo, .features { animation: fadeInUp .6s ease-out both; }
        .btn { transition: transform .15s ease, box-shadow .15s ease; }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(0,211,106,.25); }

    </style>
</head>
<body>
<div class="wrap">
    <header class="top">
        <div class="brand"><img src="{{ asset('images/aporteai-logo.png') }}" alt="" width="32" height="32" style="vertical-align:middle">Aporte<span>AI</span></div>
    </header>

    <section class="hero">
        <h1>Seu assistente de investimentos</h1>
        <p class="lead">Mais tempo para viver. Mais inteligência para investir.</p>
        <p>O mercado financeiro não precisa ocupar o seu dia inteiro. Tenha informações, análises e ferramentas para entender melhor seus investimentos, diretamente no WhatsApp.</p>
        <div class="cta">
            <a class="btn primary" href="https://w.app/qfyenx" target="_blank" rel="noopener">Conheça o AporteAI</a>
            <a class="btn" href="#demonstracao">AporteAI Assistant</a>
        </div>
    </section>

    <section class="demo" id="demonstracao">
        <h2>Demonstração ilustrativa</h2>
        <div class="bubble user">Tenho R$ 2.000 para investir este mês, mas não consegui acompanhar o mercado.</div>
        <div class="bubble bot">Posso organizar uma análise do cenário econômico, comparar alternativas de investimento e explicar seus riscos, liquidez e horizontes de aplicação.</div>
    </section>

    <section class="features">
        <div class="card">
            <h3>Análise mensal de investimentos</h3>
            <p>Exemplo de relatório PDF com análises fundamentadas.</p>
            <span class="tag">Relatórios</span>
        </div>
        <div class="card">
            <h3>Análise de mercado</h3>
            <p>Consolidação de informações de fontes financeiras.</p>
            <span class="tag">Pesquisa</span>
        </div>
        <div class="card">
            <h3>Planejamento de aportes</h3>
            <p>Análise de possibilidades de aplicação de capital.</p>
            <span class="tag">Aportes</span>
        </div>
        <div class="card">
            <h3>Tira-dúvidas</h3>
            <p>Respostas sobre investimentos, riscos e horizontes.</p>
            <span class="tag">Complementar</span>
        </div>
    </section>

    <footer>
        AporteAI · Seu assistente de investimentos. Sem promessa de rentabilidade. Funcionalidades sujeitas à homologação e ao enquadramento regulatório aplicável.
    </footer>
</div>
</body>
</html>
