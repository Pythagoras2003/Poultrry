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
type FarmPage =
  | 'dashboard'
  | 'customers'
  | 'orders'
  | 'inventory'
  | 'products'
  | 'broilers'
  | 'eggs'
  | 'notifications'
  | 'reports'
  | 'expenses'
  | 'backups'
  | 'public'
  | 'login'
  | 'register';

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
  const [currentPage, setCurrentPage] = useState<FarmPage>('public');
  const [navOpen, setNavOpen] = useState(false);
  const [darkMode, setDarkMode] = useState(false);
  const [showProductModal, setShowProductModal] = useState(false);

  useEffect(() => {
    let savedTheme: string | null = null;
    try {
      savedTheme = window.localStorage.getItem('simgci-theme');
    } catch {
      savedTheme = null;
    }

    const prefersDark = window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false;
    const initialDark = savedTheme === 'dark' || (savedTheme !== 'light' && prefersDark);
    setDarkMode(initialDark);
    document.documentElement.classList.toggle('dark-mode', initialDark);
  }, []);

  useEffect(() => {
    document.documentElement.classList.toggle('modal-open', showProductModal);
    return () => document.documentElement.classList.remove('modal-open');
  }, [showProductModal]);

  useEffect(() => {
    if (!showProductModal) {
      return;
    }

    function closeOnEscape(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        setShowProductModal(false);
      }
    }

    window.addEventListener('keydown', closeOnEscape);
    return () => window.removeEventListener('keydown', closeOnEscape);
  }, [showProductModal]);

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
      return () => {
        active = false;
      };
    }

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
          setCurrentPage(data.role === 'admin' ? 'dashboard' : 'orders');
        }
      } catch (error) {
        if (active) {
          setProfileError(`Could not load your account profile: ${getErrorMessage(error)}`);
        }
      } finally {
        active = false;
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
          setCurrentPage('login');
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
      setCurrentPage('public');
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
    setShowProductModal(true);
  }

  function cancelEditing() {
    setEditingProductId(null);
    setProductDraft(emptyProductDraft);
    setProductMessage('');
    setShowProductModal(false);
  }

  function startAddingProduct() {
    setEditingProductId(null);
    setProductDraft({ ...emptyProductDraft, price: '0.00', category: 'eggs' });
    setProductsError('');
    setProductMessage('');
    setShowProductModal(true);
  }

  function toggleTheme() {
    const nextDark = !darkMode;
    setDarkMode(nextDark);
    document.documentElement.classList.toggle('dark-mode', nextDark);
    try {
      window.localStorage.setItem('simgci-theme', nextDark ? 'dark' : 'light');
    } catch {
      return;
    }
  }

  function exportInventoryCsv() {
    const rows = [
      ['id', 'name', 'price', 'stock', 'category', 'low_stock_threshold'],
      ...products
        .filter((product) => product.is_active)
        .map((product) => [
          product.id,
          product.name,
          product.price,
          product.stock,
          product.category,
          product.low_stock_threshold,
        ]),
    ];
    const csv = rows
      .map((row) =>
        row.map((value) => `"${String(value).replace(/"/g, '""')}"`).join(','),
      )
      .join('\r\n');
    const downloadUrl = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = downloadUrl;
    link.download = 'inventory.csv';
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 0);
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
      setShowProductModal(false);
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

  const activeProducts = products.filter((product) => product.is_active);
  const totalBroilers = activeProducts
    .filter((product) => product.category.toLowerCase() === 'broiler')
    .reduce((total, product) => total + product.stock, 0);
  const totalEggs = activeProducts
    .filter((product) => product.category.toLowerCase() === 'eggs')
    .reduce((total, product) => total + product.stock, 0);
  const lowStockProducts = activeProducts.filter(
    (product) => product.stock <= product.low_stock_threshold,
  );
  const pageTitles: Record<FarmPage, string> = {
    dashboard: 'Dashboard',
    customers: 'Customers',
    orders: 'Orders',
    inventory: 'Inventory',
    products: 'Products',
    broilers: 'Broilers',
    eggs: 'Eggs',
    notifications: 'Updates',
    reports: 'Reports',
    expenses: 'Expenses',
    backups: 'Backups',
    public: 'Public',
    login: 'Login',
    register: 'Register',
  };
  const adminNavigation: Array<{ page: FarmPage; label: string }> = [
    { page: 'dashboard', label: 'Dashboard' },
    { page: 'customers', label: 'Customers' },
    { page: 'orders', label: 'Orders' },
    { page: 'inventory', label: 'Inventory' },
    { page: 'products', label: 'Products' },
    { page: 'broilers', label: 'Broilers' },
    { page: 'eggs', label: 'Eggs' },
    { page: 'notifications', label: 'Updates' },
    { page: 'reports', label: 'Reports' },
    { page: 'expenses', label: 'Expenses' },
    { page: 'backups', label: 'Backups' },
  ];
  const customerNavigation: Array<{ page: FarmPage; label: string }> = [
    { page: 'orders', label: 'My Orders' },
    { page: 'products', label: 'Products' },
    { page: 'notifications', label: 'Updates' },
    { page: 'public', label: 'Public' },
  ];
  const publicNavigation: Array<{ page: FarmPage; label: string }> = [
    { page: 'public', label: 'Public' },
    { page: 'products', label: 'Products' },
    { page: 'notifications', label: 'Updates' },
  ];
  const navigation =
    profile?.role === 'admin'
      ? adminNavigation
      : profile?.role === 'customer'
        ? customerNavigation
        : publicNavigation;

  function navigateTo(page: FarmPage) {
    setCurrentPage(page);
    setNavOpen(false);
    if (page === 'login') {
      setAuthMode('sign-in');
    } else if (page === 'register') {
      setAuthMode('register');
    }
  }

  function stockStatus(stock: number) {
    if (stock <= 0) {
      return { label: 'Out of stock', className: 'status-out-of-stock' };
    }
    if (stock > 20) {
      return { label: 'Ready', className: 'status-ready' };
    }
    if (stock > 5) {
      return { label: 'Low', className: 'status-low' };
    }
    return { label: 'Almost gone', className: 'status-almost-gone' };
  }

  function renderAuthPage() {
    const registering = currentPage === 'register';
    return (
      <div className="card login-box">
        <h1>{registering ? 'Create an account' : 'Login to Farm System'}</h1>
        <form className="legacy-form" onSubmit={(event) => void submitAuth(event)}>
          {registering && (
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
              autoComplete={registering ? 'new-password' : 'current-password'}
              type="password"
              minLength={8}
              required
              value={authFields.password}
              onChange={(event) =>
                setAuthFields({ ...authFields, password: event.target.value })
              }
            />
          </label>
          <button type="submit" disabled={authBusy || !client}>
            {authBusy ? 'Please wait…' : registering ? 'Create account' : 'Sign In'}
          </button>
        </form>
        <p className="hint">
          {registering ? 'Already have an account? ' : 'Need an account? '}
          <a
            href="#"
            onClick={(event) => {
              event.preventDefault();
              navigateTo(registering ? 'login' : 'register');
            }}
          >
            {registering ? 'Sign in' : 'Register here'}
          </a>
        </p>
        {registering && (
          <p className="hint">New accounts start as customers. Contact the farm administrator for admin access.</p>
        )}
      </div>
    );
  }

  function renderProductCatalog() {
    const catalogProducts = profile?.role === 'admin' ? visibleProducts : activeProducts;
    return (
      <div className="grid">
        {profile?.role === 'admin' && (
          <div className="card small-card">
            <h2>Add product</h2>
            <form className="legacy-form" onSubmit={(event) => void saveProduct(event)}>
              <label>
                Name
                <input
                  type="text"
                  required
                  value={productDraft.name}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, name: event.target.value })
                  }
                />
              </label>
              <label>
                Description
                <input
                  type="text"
                  value={productDraft.description}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, description: event.target.value })
                  }
                />
              </label>
              <label>
                Price
                <input
                  type="number"
                  step="0.01"
                  min="0"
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
                  type="text"
                  placeholder="bird, crate, egg"
                  value={productDraft.unit}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, unit: event.target.value })
                  }
                />
              </label>
              <label>
                Category
                <input
                  type="text"
                  placeholder="broiler, eggs"
                  required
                  value={productDraft.category}
                  onChange={(event) =>
                    setProductDraft({ ...productDraft, category: event.target.value })
                  }
                />
              </label>
              <label>
                Stock
                <input
                  type="number"
                  min="0"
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
              <button type="submit" disabled={productBusy}>
                {productBusy ? 'Saving…' : 'Save product'}
              </button>
            </form>
          </div>
        )}
        <div className="card small-card">
          <div className="section-heading">
            <h2>Product catalog</h2>
            {profile?.role === 'admin' && (
              <button className="button" type="button" onClick={startAddingProduct}>
                Add product
              </button>
            )}
          </div>
          {productsLoading ? (
            <p>Loading products…</p>
          ) : catalogProducts.length === 0 ? (
            <p className="hint">No products are available yet.</p>
          ) : (
            <div className="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>Status</th>
                    <th>Share</th>
                    {profile?.role === 'admin' && <th>Manage</th>}
                  </tr>
                </thead>
                <tbody>
                  {catalogProducts.map((product) => {
                    const status = stockStatus(product.stock);
                    const shareText = encodeURIComponent(
                      `Product update: ${product.name} - E${Number(product.price).toFixed(2)} (Stock: ${product.stock} - ${status.label}). Reply to book or order.`,
                    );
                    return (
                      <tr key={product.id}>
                        <td>{product.name}</td>
                        <td>{product.category}</td>
                        <td>E{Number(product.price).toFixed(2)}</td>
                        <td>{product.stock}</td>
                        <td>
                          <span className={`status-label ${status.className}`}>{status.label}</span>
                        </td>
                        <td>
                          <a
                            className="button whatsapp-button"
                            href={`https://wa.me/?text=${shareText}`}
                            target="_blank"
                            rel="noopener noreferrer"
                          >
                            Share
                          </a>
                        </td>
                        {profile?.role === 'admin' && (
                          <td>
                            <div className="product-actions">
                              <button
                                className="button"
                                type="button"
                                onClick={() => startEditing(product)}
                                disabled={productBusy}
                              >
                                Edit
                              </button>
                              <button
                                className="button secondary"
                                type="button"
                                onClick={() => {
                                  const action = product.is_active ? 'Archive' : 'Restore';
                                  if (window.confirm(`${action} ${product.name}?`)) {
                                    void toggleProduct(product);
                                  }
                                }}
                                disabled={productBusy}
                              >
                                {product.is_active ? 'Archive' : 'Restore'}
                              </button>
                            </div>
                          </td>
                        )}
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </div>
    );
  }

  function renderInventory() {
    const inventoryProducts = activeProducts;
    return (
      <>
        <div className="grid stats-grid">
          <div className="card stat-card eggs">
            <h3>Total broilers</h3>
            <span>{totalBroilers}</span>
          </div>
          <div className="card stat-card eggs">
            <h3>Total eggs</h3>
            <span>{totalEggs}</span>
          </div>
        </div>
        <div className="card">
          <h2>Inventory breakdown</h2>
          {productsLoading ? (
            <p>Loading inventory…</p>
          ) : inventoryProducts.length === 0 ? (
            <p className="hint">No active inventory items have been added.</p>
          ) : (
            <div className="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th>Item</th>
                    <th>Stock</th>
                    <th>Low-stock alert at</th>
                    <th>Price</th>
                    <th>Value</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  {inventoryProducts.map((product) => (
                    <tr key={product.id}>
                      <td>{product.name}</td>
                      <td>{product.stock}</td>
                      <td>{product.low_stock_threshold}</td>
                      <td>E{Number(product.price).toFixed(2)}</td>
                      <td>E{(product.stock * Number(product.price)).toFixed(2)}</td>
                      <td>
                        <button
                          className="button"
                          type="button"
                          onClick={() => startEditing(product)}
                          disabled={productBusy}
                        >
                          Edit
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
        <div className="grid">
          <div className="card">
            <h2>Fast actions</h2>
            <div className="action-grid">
              <button className="button" type="button" onClick={() => navigateTo('eggs')}>
                Record eggs
              </button>
              <button className="button" type="button" onClick={() => navigateTo('orders')}>
                New order
              </button>
              <button className="button" type="button" onClick={() => navigateTo('broilers')}>
                Update batch
              </button>
              <button className="button" type="button" onClick={startAddingProduct}>
                Add product
              </button>
              <button className="button" type="button" onClick={exportInventoryCsv}>
                Export CSV
              </button>
              <button
                className="button"
                type="button"
                disabled
                title="CSV import is still being migrated."
              >
                Import CSV
              </button>
            </div>
          </div>
        </div>
      </>
    );
  }

  function renderPublicPage() {
    return (
      <>
        <div className="card hero-card">
          <div>
            <div className="eyebrow">Live farm overview</div>
            <h2>Fresh produce. Fast replies. Friendly service.</h2>
            <p>
              Browse available broilers and eggs, share stock updates via WhatsApp,
              and follow farm updates. Online ordering is still being migrated.
            </p>
            <div className="public-actions">
              {!session ? (
                <>
                  <button className="button" type="button" onClick={() => navigateTo('login')}>
                    Login
                  </button>
                  <button className="button secondary" type="button" onClick={() => navigateTo('register')}>
                    Register
                  </button>
                </>
              ) : (
                <button className="button" type="button" onClick={() => navigateTo('orders')}>
                  My Orders
                </button>
              )}
              <a className="button whatsapp-button" href="https://wa.me/" target="_blank" rel="noopener noreferrer">
                Share
              </a>
            </div>
            <div className="hero-pills">
              <span className="hero-pill">Mobile-ready layout</span>
              <span className="hero-pill">WhatsApp sharing</span>
              <span className="hero-pill">Fresh stock updates</span>
            </div>
          </div>
          <div className="hero-metrics">
            <div className="metric-box">
              <strong>{activeProducts.length}</strong>
              <span>products ready to share</span>
            </div>
            <div className="metric-box">
              <strong>—</strong>
              <span>recent updates are being migrated</span>
            </div>
          </div>
        </div>
        <div className="grid">
          <div className="card small-card">
            <div className="section-heading">
              <h2>Current broiler batch</h2>
              <span className="table-pill ready">Live</span>
            </div>
            <p>Broiler batch tracking is being migrated. Your existing PHP system remains available.</p>
          </div>
          <div className="card small-card">
            <div className="section-heading">
              <h2>Latest updates</h2>
              <span className="table-pill warning">Fresh</span>
            </div>
            <p>Customer updates will appear here after that workflow has been migrated.</p>
          </div>
        </div>
        <div className="card">
          <div className="section-heading">
            <h2>Available products</h2>
            <span className="table-pill ready">Fast share</span>
          </div>
          {productsLoading ? (
            <p>Loading products…</p>
          ) : activeProducts.length === 0 ? (
            <p className="hint">Products will appear here when the new inventory is populated.</p>
          ) : (
            <div className="product-grid">
              {activeProducts.map((product) => {
                const status = stockStatus(product.stock);
                const shareText = encodeURIComponent(
                  `Farm update: ${product.name} - E${Number(product.price).toFixed(2)} (Stock: ${product.stock} - ${status.label}). Reply to book.`,
                );
                return (
                  <article className="product-card" key={product.id}>
                    <h3>{product.name}</h3>
                    <div className="price">E{Number(product.price).toFixed(2)}</div>
                    <p>
                      <strong>Stock:</strong> {product.stock}
                      <span className={`status-label ${status.className}`}>{status.label}</span>
                    </p>
                    <a
                      className="button whatsapp-button"
                      href={`https://wa.me/?text=${shareText}`}
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      Share
                    </a>
                    <button className="button" type="button" disabled style={{ marginTop: 10 }}>
                      Online ordering coming soon
                    </button>
                  </article>
                );
              })}
            </div>
          )}
        </div>
      </>
    );
  }

  function renderDashboard() {
    return (
      <>
        <div className="grid stats-grid">
          <div className="card stat-card total">
            <h3>Products</h3>
            <span>{activeProducts.length}</span>
          </div>
          <div className="card stat-card revenue">
            <h3>Broiler stock</h3>
            <span>{totalBroilers} units</span>
          </div>
          <div className="card stat-card today">
            <h3>Egg stock</h3>
            <span>{totalEggs} units</span>
          </div>
          <div className="card stat-card eggs">
            <h3>Low-stock items</h3>
            <span>{lowStockProducts.length}</span>
          </div>
        </div>
        <div className="grid">
          <div className="card alert-card">
            <div className="section-heading">
              <h2>Inventory alerts</h2>
            </div>
            {lowStockProducts.length > 0 ? (
              <ul className="item-list">
                {lowStockProducts.map((product) => (
                  <li key={product.id}>
                    {product.name}: {product.stock} left (alert at {product.low_stock_threshold})
                  </li>
                ))}
              </ul>
            ) : (
              <p>{activeProducts.length ? 'No low stock items detected.' : 'Inventory is not populated yet.'}</p>
            )}
          </div>
          <div className="card quick-sale">
            <h2>Quick Walk-in Egg Sale</h2>
            <p className="hint">Walk-in sales will be enabled after the stock-safe sales workflow is migrated.</p>
            <button className="button record-btn" type="button" disabled>
              Record Sale
            </button>
          </div>
        </div>
        <div className="grid">
          <div className="card">
            <h2>Broiler batch</h2>
            <p>Batch tracking is still being migrated.</p>
          </div>
          <div className="card">
            <h2>Latest notifications</h2>
            <p>Notifications will appear after the updates workflow is migrated.</p>
          </div>
        </div>
        <div className="grid">
          <div className="card">
            <h2>Recent orders</h2>
            <p>Order data has not been moved to Supabase.</p>
          </div>
          <div className="card">
            <h2>Recent egg collections</h2>
            <p>Egg collection data has not been moved to Supabase.</p>
          </div>
        </div>
      </>
    );
  }

  function renderPendingPage() {
    return (
      <div className="card">
        <h2>{pageTitles[currentPage]}</h2>
        <p>
          This section is still being migrated. Your existing PHP application and its records
          have not been changed.
        </p>
        <button className="button" type="button" onClick={() => navigateTo('inventory')}>
          Go to inventory
        </button>
      </div>
    );
  }

  function renderPage() {
    if (currentPage === 'login' || currentPage === 'register') {
      return renderAuthPage();
    }
    if (currentPage === 'public') {
      return renderPublicPage();
    }
    if (currentPage === 'dashboard') {
      return renderDashboard();
    }
    if (currentPage === 'inventory') {
      return renderInventory();
    }
    if (currentPage === 'products') {
      return renderProductCatalog();
    }
    return renderPendingPage();
  }

  const backendMessage = (() => {
    switch (backend.state) {
      case 'checking':
        return 'Checking the database connection…';
      case 'ready':
        return '';
      case 'needs-configuration':
        return backend.message;
      case 'database-not-ready':
        return 'Database setup is incomplete. Check the Supabase migration and Netlify environment variables.';
      case 'unavailable':
        return 'The backend did not respond. Check the latest Netlify deploy.';
    }
  })();

  return (
    <>
      <header>
        <div className="container header-row">
          <a
            href="/"
            className="brand-link"
            onClick={(event) => {
              event.preventDefault();
              navigateTo('public');
            }}
          >
            <div className="brand-block">
              <div id="appLogo" className="brand-mark" aria-hidden="true">
                <img src={logoUrl} alt="Simgci logo" width="72" height="72" />
              </div>
              <div>
                <h1>SIMGCI POULTRY FARM</h1>
                <p className="subtitle">
                  Track broilers, eggs, customers, orders, and progress from one dashboard.
                </p>
              </div>
            </div>
          </a>
          <div className="top-actions">
            <div className="theme-toggle">
              <span>Dark mode</span>
              <button
                id="themeSwitch"
                className={`switch${darkMode ? ' on' : ''}`}
                type="button"
                aria-pressed={darkMode}
                aria-label={darkMode ? 'Switch to light mode' : 'Switch to dark mode'}
                onClick={toggleTheme}
              >
                <span className="knob" aria-hidden="true" />
              </button>
            </div>
            {session ? (
              <>
                <span className="user-badge">
                  Logged in as {profile?.display_name || session.user.email}
                </span>
                <button className="button secondary" type="button" onClick={() => void signOut()}>
                  Logout
                </button>
              </>
            ) : (
              <>
                <button className="button" type="button" onClick={() => navigateTo('login')}>
                  Login
                </button>
                <button className="button secondary" type="button" onClick={() => navigateTo('register')}>
                  Register
                </button>
              </>
            )}
          </div>
        </div>
        <button
          id="navToggle"
          className="nav-toggle"
          type="button"
          aria-expanded={navOpen}
          aria-controls="primaryNav"
          onClick={() => setNavOpen(!navOpen)}
        >
          Menu
        </button>
        <nav
          id="primaryNav"
          className={`tab-bar left-nav is-collapsible${navOpen ? ' is-open' : ''}`}
          aria-label="Main navigation"
          onKeyDown={(event) => {
            if (event.key === 'Escape' && navOpen) {
              setNavOpen(false);
            }
          }}
        >
          {navigation.map((item) => (
            <a
              href={`#${item.page}`}
              className={currentPage === item.page ? 'active' : undefined}
              key={item.page}
              onClick={(event) => {
                event.preventDefault();
                navigateTo(item.page);
              }}
            >
              {item.label}
            </a>
          ))}
        </nav>
      </header>

      <main className="container">
        {backend.state !== 'ready' && backendMessage && (
          <div className="alert" role="status">{backendMessage}</div>
        )}
        {clientError && <div className="alert" role="alert">{clientError}</div>}
        {authError && <div className="alert" role="alert">{authError}</div>}
        {profileError && <div className="alert" role="alert">{profileError}</div>}
        {productsError && <div className="alert" role="alert">{productsError}</div>}
        {authMessage && <div className="success" role="status">{authMessage}</div>}
        {productMessage && <div className="success" role="status">{productMessage}</div>}
        {renderPage()}
      </main>

      <footer>
        <div className="container footer-row">
          <span>© {new Date().getFullYear()} Simgci Poultry Farm</span>
          <span>Designed for broiler and egg sales, customer updates, and financial tracking.</span>
        </div>
        <div className="watermark" aria-hidden="true" />
      </footer>

      <div
        id="addProductModal"
        className="modal"
        aria-hidden={!showProductModal}
        onMouseDown={(event) => {
          if (event.target === event.currentTarget) {
            cancelEditing();
          }
        }}
      >
        <div className="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="productModalTitle">
          <button className="modal-close" type="button" aria-label="Close" onClick={cancelEditing}>
            ×
          </button>
          <h2 id="productModalTitle">
            {editingProductId === null ? 'Add product' : 'Edit product'}
          </h2>
          <form className="legacy-form" onSubmit={(event) => void saveProduct(event)}>
            <label>
              Product name
              <input
                type="text"
                required
                value={productDraft.name}
                onChange={(event) =>
                  setProductDraft({ ...productDraft, name: event.target.value })
                }
              />
            </label>
            <label>
              Price (E)
              <input
                type="number"
                step="0.01"
                min="0"
                required
                value={productDraft.price}
                onChange={(event) =>
                  setProductDraft({ ...productDraft, price: event.target.value })
                }
              />
            </label>
            <label>
              Stock
              <input
                type="number"
                min="0"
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
            <label>
              Category
              <select
                value={productDraft.category || 'eggs'}
                onChange={(event) =>
                  setProductDraft({ ...productDraft, category: event.target.value })
                }
              >
                <option value="eggs">Eggs</option>
                <option value="broiler">Broiler</option>
                <option value="other">Other</option>
              </select>
            </label>
            {productsError && <div className="alert" role="alert">{productsError}</div>}
            <div className="modal-actions">
              <button type="submit" disabled={productBusy}>
                {productBusy ? 'Saving…' : editingProductId === null ? 'Create' : 'Save'}
              </button>
              <button className="button secondary modal-cancel" type="button" onClick={cancelEditing}>
                Cancel
              </button>
            </div>
          </form>
        </div>
      </div>
    </>
  );
}

export default App;
