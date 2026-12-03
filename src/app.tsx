import { useEffect, useState, type FormEvent } from 'react';
import {
  createClient,
  type Session,
  type SupabaseClient,
} from '@supabase/supabase-js';
import logoUrl from '../assets/chicken-icon.jpg';
import type { Database } from './database.types';

type Client = SupabaseClient<Database>;
type Profile = Pick<Database['public']['Tables']['profiles']['Row'], 'id' | 'role' | 'display_name'>;
type Product = Database['public']['Tables']['products']['Row'];
type ProductInsert = Database['public']['Tables']['products']['Insert'];

type BackendStatus =
  | { state: 'checking' }
  | { state: 'ready' }
  | { state: 'needs-configuration'; message: string }
  | { state: 'database-not-ready' }
  | { state: 'unavailable' };

type ProductDraft = {
  name: string;
  description: string;
  price: string;
  unit: string;
  category: string;
  stock: string;
  low_stock_threshold: string;
};

const productColumns =
  'id, name, description, price, unit, category, stock, created_at, is_active, low_stock_threshold, low_stock_notified';

const emptyProductDraft: ProductDraft = {
  name: '',
  description: '',
  price: '',
  unit: '',
  category: '',
  stock: '0',
  low_stock_threshold: '5',
};

function getErrorMessage(error: unknown): string {
  if (
    typeof error === 'object' &&
    error !== null &&
    'message' in error &&
    typeof error.message === 'string'
  ) {
    return error.message;
  }
  return 'An unexpected error occurred. Please try again.';
}

function isStringArray(value: unknown): value is string[] {
  return Array.isArray(value) && value.every((item) => typeof item === 'string');
}

function sortedProducts(products: Product[]): Product[] {
  return [...products].sort((first, second) =>
    first.category.localeCompare(second.category) || first.name.localeCompare(second.name),
  );
}

function App() {
  const [backend, setBackend] = useState<BackendStatus>({ state: 'checking' });
  const [client, setClient] = useState<Client | null>(null);
  const [clientError, setClientError] = useState('');
  const [session, setSession] = useState<Session | null>(null);
  const [profile, setProfile] = useState<Profile | null>(null);
  const [profileError, setProfileError] = useState('');
  const [profileLoading, setProfileLoading] = useState(false);
  const [authMode, setAuthMode] = useState<'sign-in' | 'register'>('sign-in');
  const [authBusy, setAuthBusy] = useState(false);
  const [authMessage, setAuthMessage] = useState('');
  const [authError, setAuthError] = useState('');
  const [authFields, setAuthFields] = useState({
    name: '',
    phone: '',
    email: '',
    password: '',
  });
  const [products, setProducts] = useState<Product[]>([]);
  const [productsLoading, setProductsLoading] = useState(false);
  const [productsError, setProductsError] = useState('');
  const [productMessage, setProductMessage] = useState('');
  const [productBusy, setProductBusy] = useState(false);
  const [editingProductId, setEditingProductId] = useState<number | null>(null);
  const [productDraft, setProductDraft] = useState<ProductDraft>(emptyProductDraft);

  useEffect(() => {
    let active = true;

    fetch('/api/health')
      .then(async (response) => {
        const result: {
          ok?: boolean;
          missing?: unknown;
          invalid?: unknown;
          database?: unknown;
        } = await response.json();
        if (!active) {
          return;
        }

        if (response.ok && result.ok) {
          setBackend({ state: 'ready' });
        } else if (isStringArray(result.missing) && result.missing.length > 0) {
          setBackend({
            state: 'needs-configuration',
            message: `Add these Netlify environment variables: ${result.missing.join(', ')}.`,
          });
        } else if (isStringArray(result.invalid) && result.invalid.includes('SUPABASE_ANON_KEY')) {
          setBackend({
            state: 'needs-configuration',
            message: 'Set SUPABASE_ANON_KEY to the Supabase Publishable key, not a Secret key.',
          });
        } else if (result.database === 'unavailable') {
          setBackend({ state: 'database-not-ready' });
        } else {
          setBackend({ state: 'unavailable' });
        }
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

  useEffect(() => {
    let active = true;

    fetch('/api/config', { cache: 'no-store' })
      .then(async (response) => {
        const result: {
          url?: unknown;
          publishableKey?: unknown;
          missing?: unknown;
          invalid?: unknown;
        } = await response.json();

        if (!response.ok) {
          if (isStringArray(result.missing) && result.missing.length > 0) {
            throw new Error(`Configure these Netlify variables: ${result.missing.join(', ')}.`);
          }
          if (isStringArray(result.invalid) && result.invalid.includes('SUPABASE_ANON_KEY')) {
            throw new Error('SUPABASE_ANON_KEY must be the Supabase Publishable key, not a Secret key.');
          }
          throw new Error('The application configuration could not be loaded.');
        }

        if (typeof result.url !== 'string' || typeof result.publishableKey !== 'string') {
          throw new Error('The application configuration response was invalid.');
        }

        if (active) {
          setClient(
            createClient<Database>(result.url, result.publishableKey, {
              auth: {
                autoRefreshToken: true,
                detectSessionInUrl: true,
                persistSession: true,
              },
            }),
          );
        }
      })
      .catch((error: unknown) => {
        if (active) {
          setClientError(getErrorMessage(error));
        }
      });

    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    if (!client) {
      return;
    }

    const {
      data: { subscription },
    } = client.auth.onAuthStateChange((_event, nextSession) => {
      setSession(nextSession);
      setAuthError('');
    });

    client.auth.getSession().then(({ data, error }) => {
      if (error) {
        setAuthError(error.message);
        return;
      }
      setSession(data.session);
    }).catch((error: unknown) => {
      setAuthError(getErrorMessage(error));
    });

    return () => subscription.unsubscribe();
  }, [client]);

  useEffect(() => {
    let active = true;
    setProfile(null);
    setProfileError('');

    if (!client || !session) {
      setProfileLoading(false);
      return () => {
        active = false;
      };
    }

    setProfileLoading(true);
    void (async () => {
      try {
        const { data, error } = await client
          .from('profiles')
          .select('id, role, display_name')
          .eq('id', session.user.id)
          .maybeSingle();
        if (!active) {
          return;
        }
        if (error) {
          setProfileError(`Could not load your account profile: ${error.message}`);
        } else if (!data) {
          setProfileError('Your account profile is missing. Contact the farm administrator.');
        } else {
          setProfile(data);
        }
      } catch (error) {
        if (active) {
          setProfileError(`Could not load your account profile: ${getErrorMessage(error)}`);
        }
      } finally {
        if (active) {
          setProfileLoading(false);
        }
      }
    })();

    return () => {
      active = false;
    };
  }, [client, session?.user.id]);

  useEffect(() => {
    if (!client) {
      return;
    }

    let active = true;
    setProductsLoading(true);
    setProductsError('');

    void (async () => {
      try {
        const { data, error } = await client
          .from('products')
          .select(productColumns)
          .order('category', { ascending: true })
          .order('name', { ascending: true });
        if (!active) {
          return;
        }
        if (error) {
          setProductsError(`Could not load inventory: ${error.message}`);
        } else {
          setProducts(data ?? []);
        }
      } catch (error) {
        if (active) {
          setProductsError(`Could not load inventory: ${getErrorMessage(error)}`);
        }
      } finally {
        if (active) {
          setProductsLoading(false);
        }
      }
    })();

    return () => {
      active = false;
    };
  }, [client, session?.user.id, profile?.role]);

  const statusText = (() => {
    switch (backend.state) {
      case 'checking':
        return 'Checking the serverless backend…';
      case 'ready':
        return 'Supabase is responding. Inventory is available; other farm workflows are still being migrated.';
      case 'needs-configuration':
        return backend.message;
      case 'database-not-ready':
        return 'The database did not pass its readiness check. Apply the Supabase migration and verify the project URL and publishable key.';
      case 'unavailable':
        return 'The Netlify health function did not respond. Check the latest deploy and its function logs.';
    }
  })();

  async function submitAuth(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!client) {
      setAuthError(clientError || 'The sign-in service is not ready.');
      return;
    }

    setAuthBusy(true);
    setAuthError('');
    setAuthMessage('');
    try {
      if (authMode === 'register') {
        const { data, error } = await client.auth.signUp({
          email: authFields.email.trim(),
          password: authFields.password,
          options: {
            emailRedirectTo: window.location.origin,
            data: {
              name: authFields.name.trim(),
              phone: authFields.phone.trim(),
            },
          },
        });
        if (error) {
          throw error;
        }
        if (data.session) {
          setAuthMessage('Account created and signed in.');
        } else {
          setAuthMessage('Account created. Check your email to confirm the address, then sign in.');
          setAuthMode('sign-in');
        }
      } else {
        const { error } = await client.auth.signInWithPassword({
          email: authFields.email.trim(),
          password: authFields.password,
        });
        if (error) {
          throw error;
        }
        setAuthMessage('Signed in successfully.');
      }
    } catch (error) {
      setAuthError(getErrorMessage(error));
    } finally {
      setAuthBusy(false);
    }
  }

  async function signOut() {
    if (!client) {
      return;
    }
    setAuthBusy(true);
    setAuthError('');
    try {
      const { error } = await client.auth.signOut();
      if (error) {
        throw error;
      }
      setAuthMessage('You have signed out.');
      setProfile(null);
    } catch (error) {
      setAuthError(getErrorMessage(error));
    } finally {
      setAuthBusy(false);
    }
  }

  function startEditing(product: Product) {
    setEditingProductId(product.id);
    setProductDraft({
      name: product.name,
      description: product.description,
      price: String(product.price),
      unit: product.unit,
      category: product.category,
      stock: String(product.stock),
      low_stock_threshold: String(product.low_stock_threshold),
    });
    setProductMessage('');
    setProductsError('');
  }

  function cancelEditing() {
    setEditingProductId(null);
    setProductDraft(emptyProductDraft);
    setProductMessage('');
  }

  async function saveProduct(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!client || profile?.role !== 'admin') {
      setProductsError('Only a farm administrator can change inventory.');
      return;
    }

    const price = Number(productDraft.price);
    const stock = Number(productDraft.stock);
    const lowStockThreshold = Number(productDraft.low_stock_threshold);
    if (
      !Number.isFinite(price) ||
      price < 0 ||
      !Number.isInteger(stock) ||
      stock < 0 ||
      !Number.isInteger(lowStockThreshold) ||
      lowStockThreshold < 0
    ) {
      setProductsError('Enter a valid non-negative price, stock count, and alert threshold.');
      return;
    }

    const values: ProductInsert = {
      name: productDraft.name.trim(),
      description: productDraft.description.trim(),
      price,
      unit: productDraft.unit.trim(),
      category: productDraft.category.trim(),
      stock,
      low_stock_threshold: lowStockThreshold,
    };

    setProductBusy(true);
    setProductsError('');
    setProductMessage('');
    try {
      const result =
        editingProductId === null
          ? await client.from('products').insert(values).select(productColumns).single()
          : await client
              .from('products')
              .update(values)
              .eq('id', editingProductId)
              .select(productColumns)
              .single();

      if (result.error) {
        throw result.error;
      }
      if (!result.data) {
        throw new Error('The inventory change was not returned by the database.');
      }

      setProducts((current) =>
        sortedProducts([
          ...current.filter((product) => product.id !== result.data.id),
          result.data,
        ]),
      );
      setProductMessage(editingProductId === null ? 'Product added.' : 'Product updated.');
      setEditingProductId(null);
      setProductDraft(emptyProductDraft);
    } catch (error) {
      setProductsError(`Could not save product: ${getErrorMessage(error)}`);
    } finally {
      setProductBusy(false);
    }
  }

  async function toggleProduct(product: Product) {
    if (!client || profile?.role !== 'admin') {
      setProductsError('Only a farm administrator can change inventory.');
      return;
    }

    setProductBusy(true);
    setProductsError('');
    setProductMessage('');
    try {
      const { data, error } = await client
        .from('products')
        .update({ is_active: !product.is_active })
        .eq('id', product.id)
        .select(productColumns)
        .single();
      if (error) {
        throw error;
      }
      setProducts((current) =>
        sortedProducts([...current.filter((item) => item.id !== product.id), data]),
      );
      setProductMessage(product.is_active ? 'Product archived.' : 'Product restored.');
    } catch (error) {
      setProductsError(`Could not update product: ${getErrorMessage(error)}`);
    } finally {
      setProductBusy(false);
    }
  }

  const visibleProducts =
    profile?.role === 'admin' ? products : products.filter((product) => product.is_active);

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
          <p className="migration-kicker">Farm inventory</p>
          <h2>Inventory is connected</h2>
          <p>
            Manage active products and stock from the Netlify app. Customer orders,
            reports, and the remaining farm workflows are still being migrated.
          </p>
        </section>

        <section className="card migration-status" aria-live="polite">
          <div>
            <h2>Database status</h2>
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

        {clientError && <p className="alert" role="alert">{clientError}</p>}
        {authError && <p className="alert" role="alert">{authError}</p>}
        {authMessage && <p className="success" role="status">{authMessage}</p>}
        {profileError && <p className="alert" role="alert">{profileError}</p>}

        {!session ? (
          <section className="card auth-card">
            <div className="section-heading">
              <div>
                <h2>{authMode === 'sign-in' ? 'Sign in' : 'Create an account'}</h2>
                <p className="muted-copy">
                  {authMode === 'sign-in'
                    ? 'Use your email and password for the Netlify app.'
                    : 'New accounts start with customer access. Farm administrators are approved separately.'}
                </p>
              </div>
              <button
                className="text-button"
                type="button"
                onClick={() => {
                  setAuthMode(authMode === 'sign-in' ? 'register' : 'sign-in');
                  setAuthError('');
                  setAuthMessage('');
                }}
              >
                {authMode === 'sign-in' ? 'Create account' : 'Back to sign in'}
              </button>
            </div>
            <form className="form-grid" onSubmit={(event) => void submitAuth(event)}>
              {authMode === 'register' && (
                <>
                  <label>
                    Full name
                    <input
                      autoComplete="name"
                      required
                      value={authFields.name}
                      onChange={(event) =>
                        setAuthFields({ ...authFields, name: event.target.value })
                      }
                    />
                  </label>
                  <label>
                    Phone
                    <input
                      autoComplete="tel"
                      required
                      value={authFields.phone}
                      onChange={(event) =>
                        setAuthFields({ ...authFields, phone: event.target.value })
                      }
                    />
                  </label>
                </>
              )}
              <label>
                Email
                <input
                  autoComplete="email"
                  type="email"
                  required
                  value={authFields.email}
                  onChange={(event) =>
                    setAuthFields({ ...authFields, email: event.target.value })
                  }
                />
              </label>
              <label>
                Password
                <input
                  autoComplete={authMode === 'sign-in' ? 'current-password' : 'new-password'}
                  type="password"
                  minLength={8}
                  required
                  value={authFields.password}
                  onChange={(event) =>
                    setAuthFields({ ...authFields, password: event.target.value })
                  }
                />
              </label>
              <button className="form-submit" type="submit" disabled={authBusy || !client}>
                {authBusy
                  ? 'Please wait…'
                  : authMode === 'sign-in'
                    ? 'Sign in'
                    : 'Create account'}
              </button>
            </form>
          </section>
        ) : (
          <section className="card account-card">
            <div>
              <h2>
                {profileLoading
                  ? 'Loading account…'
                  : `Welcome${profile?.display_name ? `, ${profile.display_name}` : ''}`}
              </h2>
              <p className="muted-copy">
                {profile?.role === 'admin'
                  ? 'Farm administrator'
                  : profile
                    ? 'Customer account'
                    : 'Checking account permissions…'}
              </p>
            </div>
            <button type="button" className="secondary-button" onClick={() => void signOut()} disabled={authBusy}>
              Sign out
            </button>
          </section>
        )}

        {profile?.role === 'admin' && (
          <section className="card inventory-editor">
            <div className="section-heading">
              <div>
                <h2>{editingProductId === null ? 'Add a product' : 'Edit product'}</h2>
                <p className="muted-copy">Stock and prices are saved directly to Supabase.</p>
              </div>
              {editingProductId !== null && (
                <button className="text-button" type="button" onClick={cancelEditing}>
                  Cancel edit
                </button>
              )}
            </div>
            {productsError && <p className="alert" role="alert">{productsError}</p>}
            {productMessage && <p className="success" role="status">{productMessage}</p>}
            <form className="form-grid product-form" onSubmit={(event) => void saveProduct(event)}>
              <label>
                Product name
                <input
                  required
                  value={productDraft.name}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, name: event.target.value })
                  }
                />
              </label>
              <label>
                Category
                <input
                  placeholder="eggs or broiler"
                  value={productDraft.category}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, category: event.target.value })
                  }
                />
              </label>
              <label>
                Price (E)
                <input
                  type="number"
                  min="0"
                  step="0.01"
                  required
                  value={productDraft.price}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, price: event.target.value })
                  }
                />
              </label>
              <label>
                Unit
                <input
                  placeholder="crate, bird, egg"
                  value={productDraft.unit}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, unit: event.target.value })
                  }
                />
              </label>
              <label>
                Stock
                <input
                  type="number"
                  min="0"
                  step="1"
                  required
                  value={productDraft.stock}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, stock: event.target.value })
                  }
                />
              </label>
              <label>
                Low-stock alert threshold
                <input
                  type="number"
                  min="0"
                  step="1"
                  required
                  value={productDraft.low_stock_threshold}
                  onChange={(event) =>
                    setProductDraft({
                      ...productDraft,
                      low_stock_threshold: event.target.value,
                    })
                  }
                />
              </label>
              <label className="form-span">
                Description
                <textarea
                  rows={2}
                  value={productDraft.description}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, description: event.target.value })
                  }
                />
              </label>
              <button className="form-submit" type="submit" disabled={productBusy}>
                {productBusy
                  ? 'Saving…'
                  : editingProductId === null
                    ? 'Add product'
                    : 'Save changes'}
              </button>
            </form>
          </section>
        )}

        {profile?.role !== 'admin' && productsError && (
          <p className="alert" role="alert">{productsError}</p>
        )}

        <section className="card inventory-card">
          <div className="section-heading">
            <div>
              <h2>{profile?.role === 'admin' ? 'Inventory' : 'Available products'}</h2>
              <p className="muted-copy">
                {profile?.role === 'admin'
                  ? 'Archived items remain available for historical records.'
                  : 'Orders will be enabled after the stock-safe order workflow is migrated.'}
              </p>
            </div>
          </div>
          {productsLoading ? (
            <p role="status">Loading inventory…</p>
          ) : visibleProducts.length === 0 ? (
            <p className="muted-copy">
              {productsError ? 'Inventory could not be loaded.' : 'No products are in the inventory yet.'}
            </p>
          ) : (
            <div className="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th>Product</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Stock</th>
                    {profile?.role === 'admin' && <th>Manage</th>}
                  </tr>
                </thead>
                <tbody>
                  {visibleProducts.map((product) => (
                    <tr key={product.id} className={!product.is_active ? 'archived-row' : undefined}>
                      <td>
                        <strong>{product.name}</strong>
                        {product.description && <div className="product-description">{product.description}</div>}
                        {!product.is_active && <span className="product-tag">Archived</span>}
                      </td>
                      <td>{product.category || '—'}</td>
                      <td>E{Number(product.price).toFixed(2)}{product.unit ? ` / ${product.unit}` : ''}</td>
                      <td>
                        {product.stock}
                        {product.is_active && product.stock <= product.low_stock_threshold && (
                          <span className="product-tag low-stock-tag">Low stock</span>
                        )}
                      </td>
                      {profile?.role === 'admin' && (
                        <td>
                          <div className="product-actions">
                            <button
                              className="secondary-button compact-button"
                              type="button"
                              onClick={() => startEditing(product)}
                              disabled={productBusy}
                            >
                              Edit
                            </button>
                            <button
                              className="text-button"
                              type="button"
                              onClick={() => void toggleProduct(product)}
                              disabled={productBusy}
                            >
                              {product.is_active ? 'Archive' : 'Restore'}
                            </button>
                          </div>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>

        <section className="migration-grid" aria-label="Migration features">
          <article className="card">
            <h2>Inventory and eggs</h2>
            <p>Product inventory is available. Egg collection tracking is next.</p>
            <span className="migration-feature-state">Inventory active</span>
          </article>
          <article className="card">
            <h2>Customers and orders</h2>
            <p>Accounts are available; order placement awaits stock-safe workflows.</p>
            <span className="migration-feature-state">In progress</span>
          </article>
          <article className="card">
            <h2>Reports and expenses</h2>
            <p>Sales summaries and expense tracking are still being migrated.</p>
            <span className="migration-feature-state">Coming next</span>
          </article>
        </section>
      </main>

      <footer className="migration-footer">
        <div className="container">
          Keep the existing PHP application available until the migrated workflows
          and account access have been tested.
        </div>
      </footer>
    </>
  );
}

export default App;
