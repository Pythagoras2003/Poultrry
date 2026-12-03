import { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import logoUrl from '../assets/chicken-icon.jpg';
import '../style.css';
import './app.css';

type BackendStatus =
  | { state: 'checking' }
  | { state: 'ready' }
  | { state: 'needs-configuration'; missing: string[] }
  | { state: 'database-not-ready' }
  | { state: 'unavailable' };

function App() {
  const [backend, setBackend] = useState<BackendStatus>({ state: 'checking' });

  useEffect(() => {
    let active = true;

    fetch('/api/health')
      .then(async (response) => {
        const result: { ok?: boolean; missing?: unknown; database?: unknown } =
          await response.json();
        if (!active) {
          return;
        }

        if (response.ok && result.ok) {
          setBackend({ state: 'ready' });
          return;
        }

        if (
          response.status === 503 &&
          Array.isArray(result.missing) &&
          result.missing.every((item): item is string => typeof item === 'string')
        ) {
          setBackend({ state: 'needs-configuration', missing: result.missing });
          return;
        }

        if (result.database === 'unavailable') {
          setBackend({ state: 'database-not-ready' });
          return;
        }

        setBackend({ state: 'unavailable' });
      })
      .catch(() => {
        if (active) {
          setBackend({ state: 'unavailable' });
        }
      });

    return () => {
      active = false;
    };
  }, []);

  const statusText = (() => {
    switch (backend.state) {
      case 'checking':
        return 'Checking the serverless backend…';
      case 'ready':
        return 'The Supabase database is responding. Farm workflows are still being migrated.';
      case 'needs-configuration':
        return `Add these Netlify environment variables: ${backend.missing.join(', ')}.`;
      case 'database-not-ready':
        return 'The database did not pass its readiness check. Apply the Supabase migration and verify the project URL and publishable key.';
      case 'unavailable':
        return 'The frontend loaded, but the Netlify health function did not respond. Check the latest deploy and its function logs.';
    }
  })();

  return (
    <>
      <header className="migration-header">
        <div className="container migration-header-row">
          <div className="brand-block">
            <img className="migration-logo" src={logoUrl} alt="" />
            <div>
              <p className="migration-kicker">Simgci Poultry Farm</p>
              <h1>Farm management</h1>
            </div>
          </div>
          <span className="migration-badge">Netlify version</span>
        </div>
      </header>

      <main className="container migration-main">
        <section className="migration-hero card">
          <p className="migration-kicker">Hosting migration</p>
          <h2>The Netlify app is online</h2>
          <p>
            The PHP upload showed a 404 because Netlify serves static files and
            does not run the existing PHP pages. This frontend is the first
            migration step; farm records and workflows will be enabled as the
            managed database and API are connected.
          </p>
        </section>

        <section className="card migration-status" aria-live="polite">
          <div>
            <h2>Backend setup</h2>
            <p>{statusText}</p>
          </div>
          <span className={`status-pill status-${backend.state}`}>
            {backend.state === 'ready'
              ? 'Connected'
              : backend.state === 'checking'
                ? 'Checking'
                : backend.state === 'needs-configuration'
                  ? 'Setup required'
                  : backend.state === 'database-not-ready'
                    ? 'Database setup'
                  : 'Unavailable'}
          </span>
        </section>

        <section className="migration-grid" aria-label="Migration features">
          <article className="card">
            <h2>Inventory and eggs</h2>
            <p>30-pack crates, singles, broilers, and stock alerts.</p>
            <span className="migration-feature-state">Being migrated</span>
          </article>
          <article className="card">
            <h2>Customers and orders</h2>
            <p>Customer accounts, order status, and stock-aware sales.</p>
            <span className="migration-feature-state">Being migrated</span>
          </article>
          <article className="card">
            <h2>Reports and expenses</h2>
            <p>Sales summaries, expenses, and net-profit reporting.</p>
            <span className="migration-feature-state">Being migrated</span>
          </article>
        </section>
      </main>

      <footer className="migration-footer">
        <div className="container">
          Keep the existing PHP application available until the migrated
          workflows have been tested.
        </div>
      </footer>
    </>
  );
}

createRoot(document.getElementById('root')!).render(<App />);
