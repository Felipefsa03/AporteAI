# Revisão da entrega 247906f — 08/12/2026

## Escopo e conclusão

Base conferida no GitHub: main a52e8a2081b0a6de367da56179da32558eefa5e5.
Entrega local encontrada: 247906fbbb63f936204923a17a3392076e4657d6,
branch fix/market-data-homologation. O diff original contém nove arquivos,
185 inserções e 42 remoções. Não estava publicado no GitHub.
O anexo `/mnt/data/Texto colado(20261209-023323).txt` não está disponível
neste executor. O prompt mestre foi recuperado da conversa de referência.
A revisão cobre o código real e os cards FEL-31, FEL-32 e FEL-30;
não certifica afirmações exclusivas do anexo inacessível.

A entrega original não satisfazia o prompt integral. Esta revisão corrige
lacunas do Data Hub; não constitui homologação operacional do piloto.

## Correções e políticas

- SGS: consulta retrospectiva de dez dias, limitada ao dia brasileiro;
  regressão do comando em 08/12 com a observação futura de 09/12.
- Indicadores vencidos são stale, preservando data_kind=indicator.
  Apenas registros atuais tornam uma execução saudável; reprocessamento
  idempotente continua saudável e preserva a chave primária da cotação.
- Focus: janela de sete dias, ordenação por data/reunião/baseCalculo,
  parâmetros RFC3986 e identidade incluindo baseCalculo. Respostas paginadas
  ou no teto de 5.000 linhas falham fechadas: não se declara cobertura completa
  de uma página truncada. Paginação integral permanece pendente.
- CVM: competência brasileira, mês anterior em 404 ou ausência de registros
  atuais. Datas internas continuam determinando frescor; fallback vencido
  também falha. Endpoint padrão usa `{YYYYMM}`; override fixo é respeitado.
- CSV: leitura por gerador, retenção da observação mais recente por identidade;
  limite de 500.000 linhas examinadas e teto configurado de identidades.
  Linha futura não esconde a observação atual do mesmo instrumento.
  O corpo HTTP e o CSV descompactado ainda são strings limitadas por bytes;
  não se afirma streaming integral de ponta a ponta.
- ZIP: mantém limites de entradas, extensão, razão e bytes; acrescenta teto
  agregado de descompressão. Erro de leitura não aceita conteúdo parcial.
- Gravação: uma transação por fonte, incluindo instrumentos, cotações e auditoria.
  Falha de persistência reverte a importação; reprocessar é a recuperação.
  Correção oficial de preço gera auditoria com valores anterior e corrigido.
- Licença: recusa antes do HTTP, incluindo revogação persistida. Não houve
  ampliação de direitos; redistribuição continua desabilitada.
- Datas impossíveis não são normalizadas silenciosamente pelo parser.
- CI: inclui explicitamente ZIP em PHP 8.3/PostgreSQL 16.

## Critérios ainda não comprovados

FEL-31: executar os quatro feeds reais em aporteai_market_hml, registrar
URL efetiva, data de consulta, bytes, duração, memória, cobertura e proveniência.
Confirmar contrato OData, suficiência do teto Focus e política de baseCalculo
quando ausente. Revisar licenças atuais com o proprietário (C07/ADR003), uso
no contexto LLM e significado de PU Venda Manha para cada consumidor.
Cotas CVM não cobrem preços negociados de FIIs; ações e FIIs permanecem
sem fonte autorizada de negociação. Payload CVM malformado falha fechado;
fallback de arquivo vazio/malformado não é certificado nesta revisão.

FEL-32: host e segredos do piloto, migrações, worker, scheduler, healthcheck,
logs, ensaio real de backup/restauração e rollback. Os scripts existentes
foram inspecionados, mas não executados sobre ambiente persistente.
A variável OPS_CONFIRM_RESTORE atualmente exige presença, não valor 1;
o runbook deve ser seguido somente em banco descartável até revisão própria.

FEL-30: segue bloqueado por FEL-31/FEL-32 e credencial de projeto autorizada.
Não foram acionados LLM, WhatsApp, pagamentos, recomendação pública ou deploy.
Nenhum gate humano foi aprovado e nenhum card foi declarado concluído.

## Ambiente de revisão

Checkout isolado, alterações preexistentes preservadas. PostgreSQL 16
em container descartável, porta apenas local; banco aporteai_testing.
Gartrol indisponível (API e banco parados), sem lease obtido. A autorização
explícita desta conversa foi usada para as correções; não foi simulada entrega
no gerenciador. O Composer do host apontava para binário temporário inexistente;
a validação PHP 8.3 é preparada em container com Composer 2 e extensões próprias.

## Reprodução

Com runtime compatível e banco **descartável** aporteai_testing:

```sh
composer validate --strict
composer install --no-interaction --prefer-dist
composer check-platform-reqs
composer test -- --filter 'MarketData|MarketEndpoint|Freshness'
composer test
```

Nunca usar RefreshDatabase no banco de homologação persistente ou de piloto.
Os testes HTTP usam respostas simuladas; não são evidência de homologação real.

## Evidência automatizada desta revisão

- Composer 2: manifesto/lock válidos, instalação sem alteração do lock e
  requisitos de plataforma satisfeitos em PHP 8.3.37.
- Suíte completa: PHP 8.3.37 + PostgreSQL 16, 187 testes e 1.160 asserções;
  resultado final aprovado. Limite de memória do executor: 512 MB, também
  declarado no CI. A tentativa anterior de 128 MB esgotou memória nos testes PNG.
- Sintaxe PHP e git diff --check aprovados.
- CI anterior da main: execução 47733403481 concluída com sucesso.
- Os testes de volume usam CSV sintético de 180.002 linhas e rejeição acima
  de 500.000 linhas; não substituem medição de um download real.
