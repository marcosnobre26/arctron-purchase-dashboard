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