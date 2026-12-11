import { useEffect, useState, type FormEvent } from 'react';
import { getJson } from '../api/client';
import type { Purchase, PurchaseListResponse } from '../api/types';
import { errorMessage } from '../lib/error';
import { formatDate, formatMoney } from '../lib/format';

const LIMIT = 20;

interface Filters {
  referenceCode: string;
  customerName: string;
  customerEmail: string;
  customerDocument: string;
  from: string;
  to: string;
  minAmount: string;
  maxAmount: string;
}

const EMPTY_FILTERS: Filters = {
  referenceCode: '',
  customerName: '',
  customerEmail: '',
  customerDocument: '',
  from: '',
  to: '',
  minAmount: '',
  maxAmount: '',
};

function buildQuery(filters: Filters, offset: number): string {
  const params = new URLSearchParams();
  if (filters.referenceCode) params.set('referenceCode', filters.referenceCode);
  if (filters.customerName) params.set('customerName', filters.customerName);
  if (filters.customerEmail) params.set('customerEmail', filters.customerEmail);
  if (filters.customerDocument) params.set('customerDocument', filters.customerDocument);
  if (filters.from && filters.to) {
    params.set('from', filters.from);
    params.set('to', filters.to);
  }
  if (filters.minAmount) params.set('minAmount', filters.minAmount);
  if (filters.maxAmount) params.set('maxAmount', filters.maxAmount);
  params.set('limit', String(LIMIT));
  params.set('offset', String(offset));
  return `?${params.toString()}`;
}

export function PurchasesPanel() {
  const [filters, setFilters] = useState<Filters>(EMPTY_FILTERS);
  const [submitted, setSubmitted] = useState<Filters>(EMPTY_FILTERS);
  const [page, setPage] = useState(0);
  const [data, setData] = useState<PurchaseListResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError(null);

    getJson<PurchaseListResponse>(`/purchases${buildQuery(submitted, page * LIMIT)}`)
      .then((response) => {
        if (!cancelled) {
          setData(response);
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
  }, [submitted, page]);

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSubmitted(filters);
    setPage(0);
  }

  function updateField(field: keyof Filters, value: string) {
    setFilters((previous) => ({ ...previous, [field]: value }));
  }

  const totalPages = data ? Math.max(1, Math.ceil(data.total / LIMIT)) : 1;

  return (
    <section className="panel">
      <h2>Compras</h2>

      <form className="filter-bar" onSubmit={handleSubmit}>
        <label>
          Referência
          <input type="text" value={filters.referenceCode} onChange={(event) => updateField('referenceCode', event.target.value)} />
        </label>
        <label>
          Nome do cliente
          <input type="text" value={filters.customerName} onChange={(event) => updateField('customerName', event.target.value)} />
        </label>
        <label>
          E-mail
          <input type="text" value={filters.customerEmail} onChange={(event) => updateField('customerEmail', event.target.value)} />
        </label>
        <label>
          CPF
          <input type="text" value={filters.customerDocument} onChange={(event) => updateField('customerDocument', event.target.value)} />
        </label>
        <label>
          De
          <input type="date" value={filters.from} onChange={(event) => updateField('from', event.target.value)} />
        </label>
        <label>
          Até
          <input type="date" value={filters.to} onChange={(event) => updateField('to', event.target.value)} />
        </label>
        <label>
          Valor mín.
          <input type="text" value={filters.minAmount} onChange={(event) => updateField('minAmount', event.target.value)} />
        </label>
        <label>
          Valor máx.
          <input type="text" value={filters.maxAmount} onChange={(event) => updateField('maxAmount', event.target.value)} />
        </label>
        <button type="submit" className="primary">
          Buscar
        </button>
      </form>

      {loading && <div className="status loading">Carregando compras…</div>}
      {!loading && error && <div className="status error">{error}</div>}

      {!loading && !error && data && (
        <>
          {data.items.length === 0 ? (
            <div className="status empty">Nenhuma compra encontrada.</div>
          ) : (
            <PurchaseTable purchases={data.items} />
          )}

          <div className="pagination">
            <button disabled={page === 0} onClick={() => setPage((previous) => previous - 1)}>
              Anterior
            </button>
            <span>
              Página {page + 1} de {totalPages} — {data.total} resultado(s)
            </span>
            <button disabled={page + 1 >= totalPages} onClick={() => setPage((previous) => previous + 1)}>
              Próxima
            </button>
          </div>
        </>
      )}
    </section>
  );
}

function PurchaseTable({ purchases }: { purchases: Purchase[] }) {
  return (
    <table>
      <thead>
        <tr>
          <th>Referência</th>
          <th>Data</th>
          <th>Cliente</th>
          <th className="num">Líquido</th>
          <th>Itens</th>
        </tr>
      </thead>
      <tbody>
        {purchases.map((purchase) => (
          <tr key={purchase.referenceCode}>
            <td>{purchase.referenceCode}</td>
            <td>{formatDate(purchase.purchasedAt)}</td>
            <td>
              {purchase.customer.name}
              <div className="muted">{purchase.customer.email}</div>
            </td>
            <td className="num">{formatMoney(purchase.netAmount)}</td>
            <td>
              <ul className="sub-items">
                {purchase.items.map((item, index) => (
                  <li key={index}>
                    {item.quantity}× {item.productName}
                  </li>
                ))}
              </ul>
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
