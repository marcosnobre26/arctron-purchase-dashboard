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

Restrições atendidas: Symfony, PostgreSQL, React, Docker, README. Os únicos
diferenciais não feitos são broker de mensagens (RabbitMQ/Kafka) e testes de
carga; detalhes em "Decisões e limitações".

## Como rodar

Do zero até o dashboard na tela. Portas: **8080** API, **5173** frontend,
**8081** WordPress/WooCommerce.

```bash
make install     # cria .env a partir de .env.example (se faltar), builda as imagens e instala o composer
make up          # sobe tudo: php, nginx, postgres, frontend, wordpress, mariadb, cron
make migrate     # aplica as migrations no banco da aplicação (PostgreSQL)
make woo-setup   # provisiona WordPress + WooCommerce (idempotente)
```

Depois abra http://localhost:5173. Se a página não carregar de primeira,
aguarde o Vite subir (o `make up` deixa o dev server em segundo plano).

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
4. `test` — cria/migra o banco de teste e roda o PHPUnit. **50 testes** no total
   (19 unit, 6 integration, 25 functional).
5. `frontend-lint` — ESLint + `tsc && vite build` do frontend.

Para rodar só um grupo:

```bash
docker compose exec php php bin/phpunit --testsuite unit          # ou integration | functional
```

Para rodar só o lint do frontend:

```bash
make frontend-lint
```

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
curl 'http://localhost:8080/purchases?referenceCode=WC-14'
```

```json
{"items":[{"referenceCode":"WC-14","purchasedAt":"2026-12-11T20:39:34+00:00","grossAmount":"155.00","discountAmount":"0.00","netAmount":"155.00","notes":null,"customer":{"name":"Ana Souza","email":"ana@example.com","document":""},"items":[{"productName":"Caneta","quantity":3,"unitPrice":"25.00","lineTotal":"75.00"},{"productName":"Caderno","quantity":2,"unitPrice":"40.00","lineTotal":"80.00"}]}],"total":1,"limit":20,"offset":0}
```

Período incompleto/invertido ou faixa invertida (`minAmount > maxAmount`)
devolve `422 invalid_query`.

### GET /purchases/metrics

As 7 métricas escalares num único JSON. Aceita `from`/`to`.

```bash
curl 'http://localhost:8080/purchases/metrics'
```

```json
{"purchasesCount":50003,"totalNetAmount":"143297459.63","averageNetAmount":"2865.78","totalDiscountAmount":"7541990.85","averageDiscountAmount":"150.83","totalProductsAmount":"150839450.48","averageProductUnitPrice":"251.40"}
```

### GET /purchases/metrics/by-customer e /by-product

Métricas agrupadas (total e média). Aceitam `from`/`to`, `limit` e `offset`.

```bash
curl 'http://localhost:8080/purchases/metrics/by-customer?limit=5'
curl 'http://localhost:8080/purchases/metrics/by-product?limit=5'
```

```json
{"totalNetAmountByCustomer":[{"customerId":"…","customerName":"Customer 0001","amount":"143042.84"}],"averageNetAmountByCustomer":[{"customerId":"…","customerName":"Customer 0001","amount":"2860.86"}]}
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
   curl 'http://localhost:8080/purchases?referenceCode=WC-14'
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

O que faria com mais tempo:

- Broker de mensagens (RabbitMQ/Kafka) e transporte async no Messenger; hoje os
  buses são síncronos.
- Testes de carga/desempenho automatizados (o benchmark atual é manual via
  `app:seed-performance` e `app:explain-metrics`).
- Ordenação de "top N" por valor no próprio SQL (hoje o frontend ordena por
  string decimal, sem `Number`).
- Frontend com cobertura de testes (hoje tem lint + type-check, sem testes de
  componente).



