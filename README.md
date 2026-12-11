# Dashboard de compras (Symfony)

Serviço de processamento e consulta de compras (desafio Arctron), com uma API
REST em Symfony + PostgreSQL e integração opcional com WooCommerce.

## Executar

```bash
cp .env.example .env      # ajuste os segredos se quiser
make install              # constrói as imagens e instala as dependências
make up                   # sobe php + nginx + postgres (+ wordpress/mariadb)
make migrate              # aplica as migrations no banco da aplicação
make woo-setup            # provisiona WordPress + WooCommerce (idempotente)
make test                 # roda a suíte (cria/migra o banco de teste)
make qa                   # lint + phpstan + deptrac + test
```

Endpoints da aplicação (via `http://localhost:8080`):

- `POST /purchases` — registra uma compra (payload com dados de cliente/produto).
- `GET  /purchases` — lista compras com filtros e paginação.
- `GET  /purchases/metrics`, `/metrics/by-customer`, `/metrics/by-product` — métricas.
- `POST /integrations/woocommerce/orders` — webhook de pedido do WooCommerce.

## Variáveis de ambiente (WooCommerce)

Todas têm default seguro no `.env.example`; apenas o secret do webhook deve ser
alterado em produção.

| Variável | Uso |
|---|---|
| `WP_PORT` | porta do host para o WordPress (default `8081`) |
| `WP_DB_NAME` / `WP_DB_USER` / `WP_DB_PASSWORD` / `WP_DB_ROOT_PASSWORD` | banco MariaDB **separado** do WordPress |
| `WP_URL` / `WP_TITLE` | URL e título do site WordPress |
| `WP_ADMIN_USER` / `WP_ADMIN_PASSWORD` / `WP_ADMIN_EMAIL` | admin do WordPress |
| `WOOCOMMERCE_WEBHOOK_SECRET` | secret compartilhado do webhook (HMAC-SHA256) |

O banco do WordPress (MariaDB) é independente do banco da aplicação
(PostgreSQL) — não há mistura.

## Passo a passo: pedido no WooCommerce → compra na API

1. **Subir tudo e provisionar** (uma vez):

   ```bash
   make up
   make woo-setup
   ```

   O `make woo-setup` instala o WordPress, o WooCommerce (moeda BRL, país BR),
   cria os produtos de exemplo "Caneta" (R$ 25,00) e "Caderno" (R$ 40,00) e
   registra o webhook `order.created` apontando para
   `http://nginx/integrations/woocommerce/orders` com o secret de
   `WOOCOMMERCE_WEBHOOK_SECRET`.

2. **Criar um pedido pela interface**:

   - Acesse `http://localhost:8081` (loja).
   - Adicione "Caneta" e "Caderno" ao carrinho e finalize a compra
     (checkout), informando nome, e-mail e endereço.

   Ao concluir, o WooCommerce enfileira a entrega do webhook `order.created`.
   Um serviço dedicado (`wordpress-cron`) dispara o cron do WordPress a cada
   minuto, então **não é preciso rodar nenhum comando** — a compra chega na
   API sozinha. **Latência medida: ~1 minuto** (42 s no teste, no pior caso o
   próximo tick de 60 s).

3. **Ver a compra na API** (o reenvio do webhook não duplica — mesmo
   `referenceCode` devolve 200):

   ```bash
   curl 'http://localhost:8080/purchases'                       # todas as compras
   curl 'http://localhost:8080/purchases?referenceCode=WC-123'  # a do pedido 123
   ```

   A compra aparece com `referenceCode = WC-<id do pedido>`, `grossAmount` =
   soma dos produtos (sem frete/impostos), `discountAmount` = desconto do
   pedido e o cliente resolvido por CPF (se houver no meta do pedido) ou por
   e-mail.

   Se quiser forçar a entrega imediatamente (sem esperar o tick do cron), use
   o atalho opcional `make woo-flush` — mas o caminho padrão já funciona
   sozinho.

> Observação: o WooCommerce padrão não tem campo de CPF. Se o pedido não tiver
> CPF no `meta_data`, o cliente é resolvido apenas por e-mail. Frete e impostos
> ficam fora do escopo (o `amount` é o bruto de produtos).
