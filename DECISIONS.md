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

**Exceção única `PurchaseReferencesUnknownEntity` para violação de FK.** O
repositório traduz `ForeignKeyConstraintViolationException` do DBAL para uma
exceção de domínio única (em vez de `CustomerNotFound`/`ProductNotFound`
separadas): o DBAL não expõe de forma confiável qual constraint falhou, e o
contrato HTTP trata os dois casos como 422 da mesma forma.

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
