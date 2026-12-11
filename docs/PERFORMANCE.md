# Prova de desempenho — métricas agregadas

Esta página documenta o `EXPLAIN ANALYZE` das 11 métricas do read model
(`PurchaseMetricsQuery`) sobre um volume de **50.000 compras** e **200.000
itens** (4 itens por compra).

## Como reproduzir

```bash
docker compose exec php php bin/console app:seed-performance --no-debug  # popula os dados
docker compose exec php php bin/console app:explain-metrics              # roda EXPLAIN e imprime a tabela
```

> O seeder usa `--no-debug`: no ambiente `dev` o middleware de profiling do
> Doctrine coleta backtrace por query e estoura a memória com os lotes grandes
> do benchmark. Em `prod` (ou com `--no-debug`) o middleware é desativado.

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

## Filtro de período: índice simples vs índice de cobertura (métricas 2–5)

O dashboard real sempre filtra por `purchased_at`. As métricas 2–5 (agregações
sobre `purchases` filtradas por período) foram medidas com
`EXPLAIN (ANALYZE, BUFFERS)` nas janelas de 1, 7 e 30 dias, em duas situações:

- **(a)** como está hoje, com `idx_purchases_purchased_at`;
- **(b)** com um índice de cobertura
  `CREATE INDEX idx_purchases_period_covering ON purchases (purchased_at)
  INCLUDE (gross_amount, net_amount, discount_amount)`, após
  `VACUUM ANALYZE purchases`.

As quatro métricas (2, 3, 4 e 5) geram planos idênticos; a tabela usa a
métrica 2 (total de compras) como representativa (as demais ficam entre 0,06 e
0,78 ms, com o mesmo plano e o mesmo número de páginas):

| Janela | Scan (a) | Tempo (a) | Heap Fetches (a) | Blocks (a) | Scan (b) | Tempo (b) | Heap Fetches (b) | Blocks (b) |
|---|---|---|---|---|---|---|---|---|
| 1 dia  | Index Scan using idx_purchases_purchased_at | 0.634 ms | n/d | 186 | Index Only Scan using idx_purchases_period_covering | 0.242 ms | 0 | 10 |
| 7 dias | Index Scan using idx_purchases_purchased_at | 0.247 ms | n/d | 218 | Index Only Scan using idx_purchases_period_covering | 0.168 ms | 0 | 20 |
| 30 dias| Index Scan using idx_purchases_purchased_at | 0.775 ms | n/d | 346 | Index Only Scan using idx_purchases_period_covering | 0.588 ms | 0 | 58 |

- **`Heap Fetches` só é reportado para `Index Only Scan`.** No caso (a) o
  PostgreSQL não emite o campo: um `Index Scan` acessa o heap para *cada* linha
  casada (é o que `Blocks` mostra — páginas de índice **e** de heap). No caso
  (b) as colunas `INCLUDE` cobrem a consulta e o acesso ao heap desaparece
  (`Heap Fetches = 0`), reduzindo a leitura de 186/218/346 páginas para
  10/20/58.

- **O ganho é real, mas sub-milissegundo.** Com os dados em shared buffers (o
  caso de um dashboard aquecido), a diferença de latência é de ~0,1–0,4 ms —
  imperceptível a 50k linhas.

### Custo de escrita

| Métrica | (a) sem cobertura | (b) com cobertura |
|---|---|---|
| INSERT de 20.000 compras (transação revertida) | 0.91 s | 0.96 s (+ ~5%) |
| Índice extra em `purchased_at` | — | ~2,5 MB (medido recém-criado) |

O índice de cobertura é um segundo B-tree sobre `purchased_at`: mantém as
páginas (e o WAL) a cada `INSERT/UPDATE/DELETE` em `purchases`, além de
duplicar as três colunas monetárias nas folhas.

## Índices propostos

- **Nenhum índice adicional é necessário.** A conclusão anterior estava certa
  para as agregações sem filtro e permanece válida agora que o filtro de período
  foi medido: o índice de cobertura transforma o `Index Scan` em
  `Index Only Scan` (0 heap fetches, 10–58 páginas vs 186–346), mas o ganho é
  sub-milissegundo a 50k linhas e custa ~5% de overhead em escrita + ~2,5 MB de
  armazenamento.

- Os filtros de data continuam atendidos por `idx_purchases_purchased_at`, e os
  joins/agrupamentos por `idx_purchase_items_purchase_id`,
  `idx_purchase_items_product_id` e `idx_purchases_customer_id_purchased_at`.

- **Reavaliar apenas se** a tabela crescer para milhões de linhas **e** essas
  agregações filtradas por período se tornarem caminho quente com cache frio.
  Nesse caso, substituir `idx_purchases_purchased_at` pelo índice de cobertura
  (mesma chave, folhas mais largas) mantém o custo de escrita praticamente
  estável em vez de adicionar um segundo índice.
