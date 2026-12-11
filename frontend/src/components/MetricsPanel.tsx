import { useEffect, useState } from 'react';
import { getJson } from '../api/client';
import type { ByCustomerMetrics, ByProductMetrics, ScalarMetrics } from '../api/types';
import { errorMessage } from '../lib/error';
import { compareAmount, formatCount, formatMoney } from '../lib/format';

interface MetricsData {
  scalar: ScalarMetrics;
  byCustomer: ByCustomerMetrics;
  byProduct: ByProductMetrics;
}

interface NamedMetric {
  name: string;
  total: string;
  average: string;
}

function periodQuery(from: string, to: string): string {
  if (!from || !to) {
    return '';
  }
  return `?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`;
}

function topByCustomer(data: ByCustomerMetrics): NamedMetric[] {
  const averageById = new Map(data.averageNetAmountByCustomer.map((m) => [m.customerId, m.amount]));
  return [...data.totalNetAmountByCustomer]
    .sort((a, b) => compareAmount(b.amount, a.amount))
    .slice(0, 5)
    .map((m) => ({ name: m.customerName, total: m.amount, average: averageById.get(m.customerId) ?? '0.00' }));
}

function topByProduct(data: ByProductMetrics): NamedMetric[] {
  const averageById = new Map(data.averageProductsAmountByProduct.map((m) => [m.productId, m.amount]));
  return [...data.totalProductsAmountByProduct]
    .sort((a, b) => compareAmount(b.amount, a.amount))
    .slice(0, 5)
    .map((m) => ({ name: m.productName, total: m.amount, average: averageById.get(m.productId) ?? '0.00' }));
}

export function MetricsPanel() {
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [data, setData] = useState<MetricsData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError(null);

    const query = periodQuery(from, to);

    Promise.all([
      getJson<ScalarMetrics>(`/purchases/metrics${query}`),
      getJson<ByCustomerMetrics>(`/purchases/metrics/by-customer${query}`),
      getJson<ByProductMetrics>(`/purchases/metrics/by-product${query}`),
    ])
      .then(([scalar, byCustomer, byProduct]) => {
        if (!cancelled) {
          setData({ scalar, byCustomer, byProduct });
          setLoading(false);
        }
      })
      .catch((err: unknown) => {
        if (!cancelled) {
          setError(errorMessage(err));
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [from, to]);

  const customers = data ? topByCustomer(data.byCustomer) : [];
  const products = data ? topByProduct(data.byProduct) : [];

  return (
    <section className="panel">
      <h2>Métricas agregadas</h2>

      <div className="filter-bar">
        <label>
          De
          <input type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
        </label>
        <label>
          Até
          <input type="date" value={to} onChange={(event) => setTo(event.target.value)} />
        </label>
        <span className="muted">preencha as duas datas para filtrar por período</span>
      </div>

      {loading && <div className="status loading">Carregando métricas…</div>}
      {!loading && error && <div className="status error">{error}</div>}

      {!loading && !error && data && (
        <>
          <div className="cards">
            {cardList(data.scalar).map((card) => (
              <div className="card" key={card.label}>
                <div className="label">{card.label}</div>
                <div className="value">{card.value}</div>
              </div>
            ))}
          </div>

          <h3>Top 5 clientes</h3>
          {customers.length === 0 ? (
            <div className="status empty">Nenhum cliente.</div>
          ) : (
            <MetricTable rows={customers} nameLabel="Cliente" />
          )}

          <h3>Top 5 produtos</h3>
          {products.length === 0 ? (
            <div className="status empty">Nenhum produto.</div>
          ) : (
            <MetricTable rows={products} nameLabel="Produto" />
          )}
        </>
      )}
    </section>
  );
}

interface CardItem {
  label: string;
  value: string;
}

function cardList(metrics: ScalarMetrics): CardItem[] {
  return [
    { label: 'Quantidade de compras', value: formatCount(metrics.purchasesCount) },
    { label: 'Valor total de compras', value: formatMoney(metrics.totalNetAmount) },
    { label: 'Valor médio de compras', value: formatMoney(metrics.averageNetAmount) },
    { label: 'Valor total de descontos', value: formatMoney(metrics.totalDiscountAmount) },
    { label: 'Valor médio de descontos', value: formatMoney(metrics.averageDiscountAmount) },
    { label: 'Valor total de produtos', value: formatMoney(metrics.totalProductsAmount) },
    { label: 'Valor médio de produtos', value: formatMoney(metrics.averageProductUnitPrice) },
  ];
}

function MetricTable({ rows, nameLabel }: { rows: NamedMetric[]; nameLabel: string }) {
  return (
    <table>
      <thead>
        <tr>
          <th>{nameLabel}</th>
          <th className="num">Total</th>
          <th className="num">Média</th>
        </tr>
      </thead>
      <tbody>
        {rows.map((row) => (
          <tr key={row.name}>
            <td>{row.name}</td>
            <td className="num">{formatMoney(row.total)}</td>
            <td className="num">{formatMoney(row.average)}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
