import { MetricsPanel } from './components/MetricsPanel';
import { PurchasesPanel } from './components/PurchasesPanel';

export default function App() {
  return (
    <div className="page">
      <header className="page-header">
        <h1>Dashboard de compras</h1>
        <p>Métricas agregadas e listagem com busca de compras.</p>
      </header>

      <MetricsPanel />
      <PurchasesPanel />
    </div>
  );
}
