# Decisões

**Symfony 7.4 LTS.** Versão mantida com suporte estendido, compatível com PHP 8.3.
A 7.2 está EOL com advisories abertos; a 8.x exigiria PHP 8.4.

**Mapeamento Doctrine em XML, não em atributos.** Atributos `#[ORM\...]` nas
entidades fariam o Doctrine vazar para dentro do domínio. Com o mapeamento em
`Infrastructure/Persistence/Doctrine/Mapping`, as classes de `Domain/Model`
não têm uma linha de framework e podem ser testadas sem o kernel.

**Identidade gerada no domínio.** Os IDs são UUIDs criados pela própria
entidade, não sequências do banco. O agregado nasce válido, sem depender de
`flush()` para ter identidade.

**Validação manual no controller.** Sem `symfony/validator`: o contrato do
payload é pequeno e fica explícito no próprio controller (e no teste funcional),
sem adicionar dependência nem vazar constraints para a camada de aplicação.

**Cliente e produto resolvidos por find-or-create (não por ID).** O payload traz
os dados do cliente e dos produtos; o handler resolve cliente por `document`
(CPF) e, em seguida, por `email`, e produto por `name`, criando quando não
existe. A exceção `PurchaseReferencesUnknownEntity` deixou de existir: não há
mais referência a entidade desconhecida neste fluxo. A segurança sob
concorrência vem das constraints `uq_products_name`, `uq_customers_email` e
`uq_customers_document`, nunca de `SELECT` prévio (ver o retry abaixo).

**Corrida no find-or-create: retry com EntityManager novo.** Duas requisições
que criam o mesmo produto ou cliente novo passam ambas pelo `SELECT` sem achar
nada, e a segunda bate numa das três constraints acima no `flush`. Antes, toda
violação de unique virava `PurchaseAlreadyRegistered`; a compra não existia e a
requisição caía num 500. Agora só `uq_purchases_reference_code` é duplicidade
de compra. As outras três viram `ConcurrentEntityCreation`, que fica em
Infrastructure e **não** estende `DomainException`: não é erro do cliente, e o
`DomainExceptionListener` não pode transformá-la em 422. O
`RetryingRegisterPurchaseHandler` é o único handler de `RegisterPurchaseCommand`
no `command.bus`. Ele envolve o handler da aplicação e, ao pegar
`ConcurrentEntityCreation`, chama `ManagerRegistry::resetManager()` e roda a
operação inteira de novo, find-or-create incluído, no máximo 3 vezes. É seguro
porque cliente, produto e compra são gravados no mesmo `flush` e na mesma
transação: o rollback não deixa nada da tentativa anterior. O reset é
necessário porque o EntityManager fecha depois de um `flush` que falha.
`resetManager()` reinicializa o serviço lazy, que é o mesmo objeto que os
repositórios receberam, então a nova tentativa usa um EntityManager novo e
aberto. Esgotadas as tentativas, a exceção sobe (500), sem nada gravado.

**Mapeamento das 11 métricas em colunas (read model).** A identidade
`produtos − descontos = compras` fecha porque cada métrica lê a coluna que lhe
corresponde e nunca deriva uma da outra (nem em SQL, nem em PHP):
`compras` → `purchases.net_amount`; `descontos` → `purchases.discount_amount`;
`produtos` (total) → `purchase_items.line_total`; `produtos` (média) →
`purchase_items.unit_price` (média do preço unitário dos itens); `compras por
produto` → `purchase_items.line_total` (valor dos itens daquele produto). Por
isso "valor médio de compras por produto" é `AVG(line_total)` agrupado por
`product_id` — par natural do total `SUM(line_total)` —, enquanto "valor médio
de produtos" (global) é `AVG(unit_price)`.

**Read model em SQL puro, fora do ORM.** `PurchaseMetricsQuery` usa
`Doctrine\DBAL\Connection` diretamente e devolve DTOs readonly
(`CustomerPurchaseMetric`, `ProductPurchaseMetric`), sem hidratar entidades. As
médias são arredondadas para duas casas no próprio banco (`ROUND(AVG(...), 2)`),
mantendo a agregação inteira no PostgreSQL.

**`PurchaseMetricsQuery` não é handler de Messenger.** As onze métricas são
métodos de um serviço de consulta, não mensagens; portanto ele não é registrado
em nenhum bus. O `query.bus` já configurado fica reservado para consultas CQRS
baseadas em mensagens, e o requisito de não registrar no `command.bus` fica
atendido por não haver mensagem de comando aqui.

**`amount` conferido no controller, não no domínio.** `amount` é o valor bruto
declarado pelo integrador; o controller confere contra a soma dos `line_total`
(usando `Money`, centavos inteiros) e devolve 422 `amount_mismatch` com
`details.declared` e `details.calculated` se divergir. É validação de entrada,
então não vira exceção de domínio.

**Ingestão idempotente: reenvio devolve 200.** O segundo envio da mesma
`referenceCode` devolve 200 com a compra já existente (em vez de 409): um webhook
que recebe 409 reenviaria em loop. A garantia continua na constraint
`uq_purchases_reference_code UNIQUE` — o `INSERT` é a fonte da verdade e, só após
a violação, a compra é relida (`findByReferenceCode`), nunca por `SELECT` prévio.

**`document` tratado como string, sem validar dígitos do CPF.** O enunciado usa
`"12345678901"` como exemplo, que não é um CPF válido pelos dígitos
verificadores; validar estritamente rejeitaria o payload de exemplo. Mantemos o
`document` como string (lookup exato), preservando o VO `Cpf` para uso futuro.

**Teto de paginação em 100.** `GET /purchases` aceita `limit`/`offset`; o
`limit` é limitado a 100 (padrão 20) para evitar consultas excessivamente
grandes.

**Serialização explícita das métricas (dinheiro como string decimal).** O
`PurchaseMetricsController` monta o JSON na mão, sem serializer automático, e
emite valores monetários como **string decimal** — nunca float — porque o
`NUMERIC` do PostgreSQL chega ao DBAL como string e um float perderia precisão.
O único campo numérico inteiro é `purchasesCount`. As datas vêm da query string
em ISO-8601; datas inválidas (ou `from` sem `to`) devolvem 422 no mesmo envelope
`{"error","message","details"}`.

**`limit`/`offset` apenas nas métricas agrupadas.** As agregações escalares
retornam uma linha; as agrupadas (por cliente/produto) crescem com o número de
entidades, então `/metrics/by-customer` e `/metrics/by-product` aceitam `limit`
e `offset` opcionais, ligados como parâmetros no SQL.

**Índice de cobertura não adotado.** A medição (docs/PERFORMANCE.md) mostrou que
`(purchased_at) INCLUDE (gross_amount, net_amount, discount_amount)` troca o
`Index Scan` por `Index Only Scan` (0 heap fetches; 10–58 páginas vs 186–346),
mas a 50k linhas as consultas já ficam em sub-milissegundo e o índice custa ~5%
de overhead em escrita + ~2,5 MB. Mantemos o `idx_purchases_purchased_at`.

**Integração WooCommerce (webhook `order.created`).** O endpoint
`POST /integrations/woocommerce/orders` valida a assinatura HMAC-SHA256
(`X-WC-Webhook-Signature`: base64 do HMAC do corpo BRUTO com o secret
compartilhado, comparada com `hash_equals` — assinatura ausente/inválida → 401
sem processar). O `WooCommerceOrderTranslator` traduz o pedido para
`RegisterPurchaseCommand` e despacha no `command.bus`, o mesmo da API própria;
a idempotência existente cobre o reenvio de webhook (mesmo `referenceCode` →
200). O bruto é a soma dos `line_items[].subtotal`, nunca o campo `total` do
Woo, que é líquido e inclui frete e impostos. Também nunca vem de
`line_items[].price` nem de `line_items[].total`, que já vêm com o desconto do
cupom: usá-los e ainda subtrair `discount_total` cobrava o desconto duas vezes
(pedido de 90,00 com cupom de 9,00 gravado com bruto 81,00). Quando o
`subtotal` não é múltiplo da quantidade (3 unidades por 100,00), o item guarda
o `subtotal` como `line_total` (100,00) e o `unit_price` arredondado meio para
cima (33,33). O bruto soma `line_total`, então nenhum centavo se perde.
`PurchaseItem` aceita esse `line_total` explícito só se ele estiver a menos de
um centavo por unidade de `unit_price × quantidade`. Sem ele, o `line_total`
continua sendo `unit_price × quantidade`, como na API própria. **Frete e
impostos ficam fora do escopo.** Sem CPF no `meta_data`, o `document` fica
`null` (coluna anulável desde a migration dedicada) e o find-or-create resolve
o cliente só por `email` — o fallback que ele já fazia.

**CORS explícito em vez de proxy.** O dashboard roda em `http://localhost:5173`
e chama a API em `http://localhost:8080` direto do navegador (origens
diferentes). Em vez de configurar um proxy no Vite (que só existiria no dev e
esconderia o problema), habilitamos CORS explícito no `nelmio/cors-bundle`,
permitindo a origem do frontend via `CORS_ALLOW_ORIGIN`. Isso reflete o cenário
real de produção, em que frontend e API ficam em origens separadas.

**WP-Cron fora da requisição + serviço dedicado.** `DISABLE_WP_CRON=true`
desliga o cron inline (que só roda com tráfego) e um container `wordpress-cron`
executa `wp cron event run --due-now` a cada 60s — o equivalente CLI de chamar
`wp-cron.php` — drenando a fila do Action Scheduler (webhooks) sem depender de
visitas ao site; foi o caminho mais simples que funciona (um `while` + `sleep`
no próprio compose, sem cron interno novo no container do WordPress).
