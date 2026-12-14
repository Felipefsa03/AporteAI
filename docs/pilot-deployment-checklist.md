# Checklist de deploy do piloto — AporteAI (FEL-32)

**Objetivo:** preparar o primeiro ambiente privado (piloto fechado) sem deploy automatizado, com integrações desligadas até homologação.

## 1. Acessos e pré-condições

- [ ] Host Ubuntu Server LTS definido (2 vCPU, 4 GB RAM, 60–80 GB SSD).
- [ ] Acesso SSH/painel com permissão administrativa.
- [ ] Domínio/subdomínio privado configurado (DNS).
- [ ] Cofre de segredos disponível (APP_KEY, senha do banco, tokens).
- [ ] Armazenamento externo de backups configurado.
- [ ] Permissão de leitura do repositório para deploy.

## 2. Runtime

- [ ] PHP 8.3+ com extensões do `composer.lock`.
- [ ] Composer 2.
- [ ] Nginx + PHP-FPM 8.3.
- [ ] PostgreSQL 16 (socket privado, sem escuta de rede).
- [ ] Fila em banco (`QUEUE_CONNECTION=database`) + worker systemd/Supervisor.
- [ ] Scheduler opt-in (flags desligadas por padrão).

## 3. Banco de dados

- [ ] Banco isolado `aporteai_pilot` (nunca reutilizar local/testing).
- [ ] Usuário dedicado com privilégios mínimos.
- [ ] Migrações aplicadas (`php artisan migrate --force`).
- [ ] Seeder de piloto executado (dados fictícios).

## 4. Segredos e flags iniciais

```
APP_ENV=production
APP_DEBUG=false
DB_CONNECTION=pgsql
QUEUE_CONNECTION=database
PILOT_ENABLED=false
ADVISORY_AUTHORIZED=false
LLM_ENABLED=false
PROSPECT_BOT_ENABLED=false
PROSPECT_BOT_LLM_ENABLED=false
MARKET_SCHEDULER_ENABLED=false
SCHEDULER_BILLING_ENABLED=false
SCHEDULER_REPORT_ENABLED=false
SMS_DRIVER=log
```

Segredos (`APP_KEY`, senha do banco, credenciais WhatsApp/IA/cobrança) fora do repositório e fora de logs.

## 5. Release e migrações

- [ ] Checkout no SHA validado.
- [ ] `composer install --no-dev --optimize-autoloader`.
- [ ] Migrações aplicadas com backup prévio.
- [ ] Caches reconstruídos (`config:cache`, `route:cache`, `view:cache`).
- [ ] Nginx/HTTPS configurado com TLS válido.

## 6. Worker e scheduler

- [ ] Worker de fila ativo (queue real).
- [ ] Scheduler desligado até homologação de dados (FEL-31).
- [ ] Comando de verificação de fila executado sem rede.

## 7. Observabilidade

- [ ] Rota `/up` respondendo.
- [ ] Logs com redação de segredos (`RedactingProcessor`).
- [ ] Métricas ops (`/ops/metrics`) com token.

## 8. Backup e rollback

- [ ] Backup diário criptografado fora do servidor (retenção 14 dias).
- [ ] Backup adicional antes de migrações.
- [ ] Teste de restauração executado.
- [ ] Plano de rollback documentado (interromper workers, retornar release, reconstruir caches).

## 9. Smoke tests

- [ ] Login do proprietário com MFA.
- [ ] Painel renderiza todas as páginas.
- [ ] Webhook WhatsApp verify (challenge).
- [ ] Healthcheck `/up` e `/ops/health`.
- [ ] Nenhum dado real de investidor (piloto fictício).

## 10. Aprovação

- [ ] Gate de infraestrutura (12 critérios) validado.
- [ ] Evidências registradas (logs, screenshots, runbook).
- [ ] Aprovação humana para avançar.
