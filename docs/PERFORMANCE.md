# Prova de desempenho — métricas agregadas

Esta página documenta o `EXPLAIN ANALYZE` das 11 métricas do read model
(`PurchaseMetricsQuery`) sobre um volume de **50.000 compras** e **200.000
itens** (4 itens por compra).

## Como reproduzir

```bash
docker compose exec php php bin/seed_performance_data.php   # popula os dados
docker compose exec php php bin/explain_metrics.php          # roda EXPLAIN e imprime a tabela
```

O seeder gera valores determinísticos e encerra verificando a identidade:

```
Identity check (produtos - descontos - compras = 0): 0.00
```

## Resultado (`EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON)`)

| Métrica                               | Tipo de scan                                                              | Tempo (ms) | Índice usado |
|---------------------------------------|---------------------------------------------------------------------------|------------|--------------|
| 1. Quantidade de compras              | Seq Scan on purchases                                                     | 7.02       | não          |
| 2. Valor total de compras             | Seq Scan on purchases                                                     | 7.54       | não          |
| 3. Valor médio de compras             | Seq Scan on purchases                                                     | 11.04      | não          |
| 4. Valor total de descontos           | Seq Scan on purchases                                                     | 10.85      | não          |
| 5. Valor médio de descontos           | Seq Scan on purchases                                                     | 7.83       | não          |
| 6. Valor total de produtos            | Seq Scan on purchase_items + Seq Scan on purchases                        | 81.41      | não          |
| 7. Valor médio de produtos            | Seq Scan on purchase_items + Seq Scan on purchases                        | 55.72      | não          |
| 8. Valor total de compras por cliente | Seq Scan on purchases + Seq Scan on customers                             | 74.51      | não          |
| 9. Valor médio de compras por cliente | Seq Scan on purchases + Seq Scan on customers                             | 71.07      | não          |
| 10. Valor total de compras por produto| Seq Scan on purchase_items + Seq Scan on products + Seq Scan on purchases | 280.26     | não          |
| 11. Valor médio de compras por produto| Seq Scan on purchase_items + Seq Scan on products + Seq Scan on purchases | 275.69     | não          |

## Leitura dos resultados

- **As agregações de tabela completa usam `Seq Scan` — e isso é o correto.**
  `COUNT/SUM/AVG` sobre a tabela inteira (sem `WHERE`) precisa ler todas as
  linhas; um índice não reduz esse trabalho e, na prática, um *index scan* +
  fetch seria mais caro. As métricas 1–11 da tabela são a versão "sem filtro"
  do dashboard, então `Seq Scan` é o plano esperado.

- **O filtro de período (`purchased_at` entre X e Y) usa o índice existente.**
  Todas as métricas aceitam `$from`/`$to`. Para faixas seletivas, o PostgreSQL
  troca o `Seq Scan` por `Index Scan using idx_purchases_purchased_at`:

  ```
  -> Index Scan using idx_purchases_purchased_at on purchases
     Index Cond: (purchased_at >= (now() - '1 day'::interval))
     Execution Time: 0.235 ms
  ```

  Para faixas largas (ex.: 30 dias ≈ 8% das linhas) o planejador prefere
  `Seq Scan`, o que também é a escolha certa de custo.

## Índices propostos

- **Nenhum índice adicional é necessário** para as métricas atuais. As
  agregações sem filtro são varreduras completas por natureza, e os filtros de
  data já são atendidos pelos índices criados na migração:
  - `idx_purchases_purchased_at` (filtro por data em `purchases`);
  - `idx_purchases_customer_id_purchased_at` (agregações por cliente com data);
  - `idx_purchase_items_purchase_id` (join `purchase_items → purchases`);
  - `idx_purchase_items_product_id` (agregações por produto).

- Se futuramente o dashboard passar a filtrar/agregar itens por
  `(product_id, ...)` de forma muito seletiva, um índice composto
  `purchase_items (purchase_id, product_id)` poderia cobrir o join + group
  simultaneamente; hoje não há ganho mensurável que justifique criá-lo.
