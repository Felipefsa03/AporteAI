# Homologação de dados de mercado — AporteAI (FEL-31)

**Data de referência:** 14/12/2026  
**Ambiente:** local isolado — PHP 8.5.12 + PostgreSQL 16.10 (banco `aporteai`), sem credenciais externas.  
**Comando:** `php artisan market:sync {source}`

## Resultados por fonte

| Fonte | Resultado | stored | stale | rejected | Observação |
|---|---|---|---|---|---|
| `bcb_selic` | OK | 1 | 10 | 0 | Indicador atual persistido; 10 observações anteriores marcadas stale (janela de 10 dias). |
| `bcb_focus` | OK | 128 | 32 | 0 | Expectativas com `baseCalculo` na identidade; ordenação determinística. |
| `tesouro_prices` | Falha (sem dados atuais) | 0 | 150 | 0 | Base mais recente 11/12/2026; max_age 24h torna tudo stale em 14/12. Ingestão funciona, mas sem dado atual. |
| `cvm_funds` | Falha (sem dados atuais + fallback) | 0 | 0 | 0 | Dezembro ingerido, mas todos os registros são stale (>48h); fallback para novembro excede limite de descompressão e falha. |

## Alterações realizadas

- `TesouroCsvAdapter`: linhas com preço inválido/não positivo (ex.: `0,00` de títulos não ofertados) são ignoradas em vez de abortar a ingestão.
- `CvmInfDiarioZipAdapter`: cotas inválidas/não positivas (zeros e negativos) são ignoradas em vez de abortar a ingestão.

## Achados

1. **Frescor sobre fins de semana**: max_age de 24h (Tesouro) e 48h (CVM) torna os dados stale em segundas-feiras, mesmo com a última atualização válida (sexta-feira). Recomenda-se revisar a política de validade para cobrir fins de semana/feriados ou ajustar o scheduler para dias úteis.
2. **Fallback de competência CVM**: o fallback para o mês anterior quando o mês atual está stale baixa um arquivo maior e excede o limite de descompressão. O fallback deveria ocorrer apenas por 404 (mês ainda não publicado), não por dados stale.
3. **BCB SGS**: anomalia de data futura já tratada pela janela temporal de 10 dias; nenhum registro futuro persistido nesta rodada.
4. **BCB Focus**: `baseCalculo` persistido; ordenação explícita funciona.

## Conclusão

A ingestão está funcional para BCB Selic e BCB Focus com dados atuais. Tesouro e CVM ingerem corretamente, mas não possuem dados atuais na data de referência (14/12/2026) devido à política de frescor. A homologação completa (contexto de mercado aprovado para FEL-30) depende de:
- Ajuste da política de validade para fins de semana, ou execução em dia útil com dados de 1 dia.
- Execução em host de piloto com data alinhada ao feed (recomendado 08/12/2026, conforme adendo anterior).

Nenhuma recomendação personalizada foi habilitada (gates C01–C04 permanecem abertos).
