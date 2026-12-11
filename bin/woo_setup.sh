#!/bin/bash
#
# Idempotent provisioning of WordPress + WooCommerce for the local integration
# environment. Safe to run multiple times.
#
# Usage: make woo-setup   (or: bash bin/woo_setup.sh)

set -euo pipefail
cd "$(dirname "$0")/.."

# Load .env so the shell has the WooCommerce provisioning variables.
set -a
# shellcheck disable=SC1091
source .env
set +a

WP_URL="${WP_URL:-http://localhost:8081}"
WP_TITLE="${WP_TITLE:-Loja}"
WP_ADMIN_USER="${WP_ADMIN_USER:-admin}"
WP_ADMIN_PASSWORD="${WP_ADMIN_PASSWORD:-admin}"
WP_ADMIN_EMAIL="${WP_ADMIN_EMAIL:-admin@example.com}"
WP_DB_NAME="${WP_DB_NAME:-wordpress}"
WP_DB_USER="${WP_DB_USER:-wordpress}"
WP_DB_PASSWORD="${WP_DB_PASSWORD:-wordpress}"
WOOCOMMERCE_WEBHOOK_SECRET="${WOOCOMMERCE_WEBHOOK_SECRET:-}"

if [ -z "$WOOCOMMERCE_WEBHOOK_SECRET" ]; then
    echo "ERROR: WOOCOMMERCE_WEBHOOK_SECRET is not set in .env" >&2
    exit 1
fi

wp() {
    docker compose run --rm wp-cli wp "$@"
}

echo "Starting WordPress + MariaDB..."
docker compose up -d wordpress wordpress-db

echo "Waiting for MariaDB to be ready..."
until docker compose exec -T wordpress-db healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; do
    sleep 2
done

# 1. wp-config.php (idempotent).
if ! docker compose exec -T wordpress test -f /var/www/html/wp-config.php; then
    echo "Creating wp-config.php..."
    wp config create \
        --dbname="$WP_DB_NAME" \
        --dbuser="$WP_DB_USER" \
        --dbpass="$WP_DB_PASSWORD" \
        --dbhost=wordpress-db \
        --skip-check
fi

# 1b. Disable per-request WP-Cron: the dedicated wordpress-cron service triggers
# it every minute instead (no traffic needed for the webhook queue to drain).
wp config set DISABLE_WP_CRON true --raw --type=constant >/dev/null

# 2. WordPress core install (idempotent).
if ! wp core is-installed 2>/dev/null; then
    echo "Installing WordPress..."
    wp core install \
        --url="$WP_URL" \
        --title="$WP_TITLE" \
        --admin_user="$WP_ADMIN_USER" \
        --admin_password="$WP_ADMIN_PASSWORD" \
        --admin_email="$WP_ADMIN_EMAIL" \
        --skip-email
fi

# 3. Install + activate WooCommerce (idempotent).
status="$(wp plugin list --name=woocommerce --field=status --format=csv 2>/dev/null || true)"
if [ -z "$status" ]; then
    echo "Installing WooCommerce..."
    wp plugin install woocommerce --activate
elif [ "$status" != "active" ]; then
    wp plugin activate woocommerce
fi

# 4. Minimal store setup (BRL currency, BR country).
wp option update woocommerce_currency BRL
wp option update woocommerce_default_country BR:SP
wp option update woocommerce_store_address "Rua Exemplo, 123"
wp option update woocommerce_store_city "Sao Paulo"

# 5. Two sample products (idempotent by SKU).
create_product() {
    local sku="$1" name="$2" price="$3"
    local existing
    existing="$(wp wc product list --sku="$sku" --field=id --user=1 2>/dev/null || true)"
    if [ -z "$existing" ]; then
        wp wc product create --name="$name" --type=simple --regular_price="$price" --sku="$sku" --user=1
    fi
}
create_product caneta "Caneta" "25.00"
create_product caderno "Caderno" "40.00"

# 6. Webhook for order.created -> Symfony (idempotent by delivery URL).
webhooks="$(wp wc webhook list --fields=delivery_url --format=csv --user=1 2>/dev/null || true)"
if ! grep -Fq 'http://nginx/integrations/woocommerce/orders' <<<"$webhooks"; then
    echo "Creating order.created webhook..."
    wp wc webhook create \
        --user=1 \
        --name="Symfony purchases" \
        --topic=order.created \
        --delivery_url="http://nginx/integrations/woocommerce/orders" \
        --secret="$WOOCOMMERCE_WEBHOOK_SECRET" \
        --status=active
fi

echo ""
echo "WooCommerce provisioning complete."
echo "  WordPress admin: $WP_URL/wp-admin (user: $WP_ADMIN_USER)"
echo "  Shop:            $WP_URL"
