# Dashboard de compras

Sistema que processa compras (API própria ou webhook do WooCommerce), guarda em
PostgreSQL e expõe métricas agregadas e uma listagem com busca num dashboard
React.

## O que está implementado

Os cinco requisitos de `docs/DESAFIO.md`:

| Requisito | Onde está | Status |
|---|---|---|
| 1. Processar compras (referência, descontos, valor, data, produtos, cliente, observações) | `POST /purchases` — [RegisterPurchaseController](src/Purchase/Infrastructure/Http/RegisterPurchaseController.php) | completo |
| 2. Consultar compras com filtros (referência, cliente, data, valor) | `GET /purchases` — [ListPurchasesController](src/Purchase/Infrastructure/Http/ListPurchasesController.php) | completo |
| 3. Dados agregados (11 métricas) | `GET /purchases/metrics` — [PurchaseMetricsController](src/Purchase/Infrastructure/Http/PurchaseMetricsController.php) | completo |
| 4. Frontend com dashboard + listagem com busca | [frontend/](frontend/) (React + Vite + TypeScript), http://localhost:5173 | completo |
| 5. Integrar com uma plataforma de e-commerce | WooCommerce — [Ecommerce/WooCommerce](src/Purchase/Infrastructure/Ecommerce/WooCommerce/) | completo |

Restrições atendidas: Symfony, PostgreSQL, React, Docker, README. Alguns
diferenciais do enunciado não foram feitos (ex.: broker de mensagens, GraphQL);
veja "Decisões e limitações".

## Como rodar

Do zero até o dashboard na tela. Portas: **8080** API, **5173** frontend,
**8081** WordPress/WooCommerce.

```bash
make install     # cria .env a partir de .env.example (se faltar), builda as imagens e instala o composer
make up          # sobe tudo: php, nginx, postgres, frontend, wordpress, mariadb, cron
make migrate     # aplica as migrations no banco da aplicação (PostgreSQL)
make demo-data   # opcional: popula o dashboard com 30 clientes, 15 produtos e 200 compras
make woo-setup   # provisiona WordPress + WooCommerce (idempotente)
```

Depois abra http://localhost:5173. Se a página não carregar de primeira,
aguarde o Vite subir (o `make up` deixa o dev server em segundo plano).

O `make demo-data` é opcional: sem ele o dashboard abre vazio (o `woo-setup`
cria produtos, não compras). Ele usa o `app:seed-performance` com parâmetros
menores (30 clientes, 15 produtos, 200 compras espalhadas nos últimos 90 dias,
descontos variados), suficiente para todos os filtros e métricas terem o que
mostrar.

Variáveis do `.env.example` (todas com default seguro; ajuste os segredos):

- `DATABASE_URL`, `POSTGRES_DB/USER/PASSWORD/PORT` — banco PostgreSQL da aplicação.
- `HTTP_PORT` — porta da API (8080).
- `WP_PORT`, `WP_DB_*`, `WP_URL`, `WP_TITLE`, `WP_ADMIN_*` — WordPress/WooCommerce.
- `WOOCOMMERCE_WEBHOOK_SECRET` — secret do webhook (HMAC-SHA256).
- `FRONTEND_PORT`, `VITE_API_URL`, `CORS_ALLOW_ORIGIN` — dashboard.

## Como testar

```bash
make qa
```

`make qa` roda, nesta ordem:

1. `lint` — PHP-CS-Fixer (dry-run).
2. `stan` — PHPStan no nível máximo.
3. `deptrac` — regras de arquitetura, `--fail-on-uncovered`.
4. `test` — cria/migra o banco de teste e roda o PHPUnit. **67 testes** no total
   (25 unit, 11 integration, 31 functional).
5. `frontend-lint` — ESLint + `tsc && vite build` do frontend.

Para rodar só um grupo:

```bash
docker compose exec php php bin/phpunit --testsuite unit          # ou integration | functional
```

Para rodar só o lint do frontend:

```bash
make frontend-lint
```

O seeder de **volume** usado no benchmark de desempenho é o
`app:seed-performance` (`docker compose exec php php bin/console
app:seed-performance --no-debug`, 50.000 compras). É separado do
`make demo-data`, que usa o mesmo comando com parâmetros menores.

## A API

Base: `http://localhost:8080`. Erros usam o envelope `{"error","message","details"}`.

### POST /purchases

Registra uma compra. O cliente e os produtos são resolvidos por
find-or-create (não por ID). Valores monetários são strings decimais.

```bash
curl -X POST http://localhost:8080/purchases \
  -H 'Content-Type: application/json' \
  -d '{
    "referenceCode": "ABC-123",
    "purchasedAt": "2026-12-10T14:00:00+00:00",
    "amount": "90.00",
    "discountAmount": "10.00",
    "notes": "Produto enviado por SEDEX",
    "customer": { "name": "Fulano", "email": "f@ex.com", "document": "12345678901" },
    "items": [
      { "productName": "Caneta", "quantity": 2, "unitPrice": "25.00" },
      { "productName": "Caderno", "quantity": 1, "unitPrice": "40.00" }
    ]
  }'
```

Resposta `201 Created`:

```json
{"referenceCode":"ABC-123","purchasedAt":"2026-12-10T14:00:00+00:00","grossAmount":"90.00","discountAmount":"10.00","netAmount":"80.00","notes":"Produto enviado por SEDEX"}
```

- `amount` é o bruto declarado; se divergir da soma dos itens, devolve
  `422 amount_mismatch`:

```json
{"error":"amount_mismatch","message":"The declared amount does not match the sum of the item line totals.","details":{"declared":"99.00","calculated":"50.00"}}
```

- Reenvio da mesma `referenceCode` devolve `200` com a compra existente
  (ingestão idempotente; nunca duplica).
- Payload inválido devolve `422 invalid_payload` com `details` campo a campo.

### GET /purchases

Lista compras com filtros. Parâmetros de query, todos opcionais e combináveis:
`referenceCode`, `customerName` (parcial, case-insensitive), `customerEmail`,
`customerDocument`, `from`, `to`, `minAmount`, `maxAmount`, `limit` (teto 100,
padrão 20), `offset`.

```bash
curl 'http://localhost:8080/purchases?referenceCode=PERF-000001'
```

```json
{"items":[{"referenceCode":"PERF-000001","purchasedAt":"2026-12-12T11:53:37+00:00","grossAmount":"121.15","discountAmount":"0.00","netAmount":"121.15","notes":null,"customer":{"name":"Customer 0001","email":"customer0001@example.com","document":"00000000001"},"items":[{"productName":"Product 0001","quantity":1,"unitPrice":"10.00","lineTotal":"10.00"},{"productName":"Product 0002","quantity":4,"unitPrice":"10.05","lineTotal":"40.20"},{"productName":"Product 0003","quantity":2,"unitPrice":"10.10","lineTotal":"20.20"},{"productName":"Product 0004","quantity":5,"unitPrice":"10.15","lineTotal":"50.75"}]}],"total":1,"limit":20,"offset":0}
```

Período incompleto/invertido ou faixa invertida (`minAmount > maxAmount`)
devolve `422 invalid_query`. Cliente sem CPF devolve `"document": null`, não
string vazia.

### GET /purchases/metrics

As 7 métricas escalares num único JSON. Aceita `from`/`to`. Exemplo com
`make demo-data` (200 compras):

```bash
curl 'http://localhost:8080/purchases/metrics'
```

```json
{"purchasesCount":200,"totalNetAmount":"52692.00","averageNetAmount":"263.46","totalDiscountAmount":"2558.00","averageDiscountAmount":"12.79","totalProductsAmount":"55250.00","averageProductUnitPrice":"23.01"}
```

### GET /purchases/metrics/by-customer e /by-product

Métricas agrupadas (total e média). Aceitam `from`/`to`, `limit` e `offset`.

```bash
curl 'http://localhost:8080/purchases/metrics/by-customer?limit=5'
curl 'http://localhost:8080/purchases/metrics/by-product?limit=5'
```

```json
{"totalNetAmountByCustomer":[{"customerId":"…","customerName":"Customer 0001","amount":"1830.85"}],"averageNetAmountByCustomer":[{"customerId":"…","customerName":"Customer 0001","amount":"261.55"}]}
```

### POST /integrations/woocommerce/orders

Webhook do WooCommerce. Valida a assinatura `X-WC-Webhook-Signature`
(HMAC-SHA256 do corpo bruto). Assinatura ausente ou inválida devolve
`401 invalid_signature`; válida devolve `201` (ou `200` no reenvio).

```json
{"error":"invalid_signature","message":"Invalid webhook signature."}
```

## A integração com WooCommerce

Passo a passo para criar um pedido e vê-lo na API:

1. **Provisionar** (uma vez):

   ```bash
   make up
   make woo-setup
   ```

   Isso instala WordPress + WooCommerce (moeda BRL, país BR), cria os produtos
   "Caneta" (R$ 25,00) e "Caderno" (R$ 40,00) e registra o webhook
   `order.created` para `http://nginx/integrations/woocommerce/orders`.

2. **Criar o pedido** em http://localhost:8081: adicione os produtos ao
   carrinho e finalize o checkout com nome, e-mail e endereço.

3. **Esperar a entrega**. A entrega do webhook é assíncrona e depende do
   WP-Cron, que um serviço dedicado (`wordpress-cron`) dispara a cada minuto.
   **A compra leva até ~60 segundos** para aparecer (medido: 42 s). Não é
   preciso rodar nenhum comando.

   ```bash
   curl 'http://localhost:8080/purchases'                        # lista todas
   curl 'http://localhost:8080/purchases?referenceCode=WC-15'    # troque 15 pelo id do seu pedido
   ```

   Se quiser forçar agora, use o atalho opcional `make woo-flush` (roda
   `wp action-scheduler run`); o caminho padrão funciona sozinho.

## Arquitetura

Hexagonal com DDD tático e separação leitura/escrita: comandos usam o
`command.bus` e persistem pelo ORM; consultas usam SQL puro via DBAL e DTOs
readonly. O domínio não conhece framework (mapeamento em XML, validação manual
no controller).

```
src/
  Purchase/
    Domain/          # entidades, value objects, exceções e portas de repositório
    Application/     # comandos/handlers e DTOs de leitura (casos de uso)
    Infrastructure/  # Http, Persistence (Doctrine/Dbal), Cli e adaptador WooCommerce
  Shared/
    Domain/          # value objects genéricos
    Infrastructure/  # integrações genéricas (Symfony)
```

Regra do Deptrac: `Domain` não depende de nada; `Application` depende de
`Domain`; `Infrastructure` depende de `Domain`, `Application` e do framework.
Verifique com `make deptrac` (roda com `--fail-on-uncovered`).

As decisões de design estão em [DECISIONS.md](DECISIONS.md) (não repetidas
aqui) e a prova de desempenho dos índices em
[docs/PERFORMANCE.md](docs/PERFORMANCE.md).

## Decisões e limitações

- Decisões: [DECISIONS.md](DECISIONS.md).
- Prova de desempenho (EXPLAIN): [docs/PERFORMANCE.md](docs/PERFORMANCE.md).

- Fuso horário: as datas são gravadas em UTC. Data recebida sem fuso, inclusive
  nos filtros por dia, é lida no horário de São Paulo; fuso explícito é
  respeitado. Para lojas em outros fusos, o valor precisaria ser configurável.

O que faria com mais tempo:

- Broker de mensagens (RabbitMQ/Kafka) e transporte async no Messenger; hoje os
  buses são síncronos.
- Testes de carga/desempenho automatizados (o benchmark atual é manual via
  `app:seed-performance` e `app:explain-metrics`).
- Ordenação de "top N" por valor no próprio SQL (hoje o frontend ordena por
  string decimal, sem `Number`).
- Frontend com cobertura de testes (hoje tem lint + type-check, sem testes de
  componente).
- Conferência do `amount` no controller: hoje o controller soma os `line_total`
  para conferir o bruto declarado, e o `Purchase::register()` soma de novo para
  gravar o `gross_amount` — duas somas em lugares diferentes, risco de
  divergirem. O domínio deveria receber o valor declarado e conferir
  internamente.
- Colunas derivadas não mapeadas: `gross_amount` e `net_amount` não estão na
  entidade, então o repositório as grava num `UPDATE` depois do `INSERT` (mesma
  transação). Mapeá-las como campos read-only no XML eliminaria o comando
  extra. (`line_total` já é mapeado: o item guarda o total da linha.)
- Autenticação/autorização: os endpoints da API não têm nenhuma — o enunciado
  não pediu, mas em produção seriam necessárias (token na borda, sem alcançar o
  domínio). O webhook do WooCommerce já valida assinatura HMAC-SHA256.



