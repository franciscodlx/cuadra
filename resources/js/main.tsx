import '@fontsource-variable/atkinson-hyperlegible-next';
import '@fontsource-variable/bricolage-grotesque/standard.css';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { boot } from './boot';
import { installFormA11y } from './lib/form-a11y';
import { CardPage } from './pages/CardPage';
import { CounterPage } from './pages/CounterPage';
import { Home } from './pages/Home';
import { OrganizerPage } from './pages/Organizer';
import { PoolPage } from './pages/PoolPage';
import { TablePage } from './pages/TablePage';

function Page() {
  const poolId = boot.poolId ?? '';
  switch (boot.page) {
    case 'organizer':
      return <OrganizerPage />;
    case 'pool':
      return <PoolPage poolId={poolId} slotId={boot.slotId} />;
    case 'table':
      return <TablePage poolId={poolId} />;
    case 'counter':
      return <CounterPage poolId={poolId} />;
    case 'card':
      return <CardPage poolId={poolId} />;
    default:
      return <Home />;
  }
}

installFormA11y();
const root = document.getElementById('root');
if (root) {
  createRoot(root).render(
    <StrictMode>
      <Page />
    </StrictMode>,
  );
}
