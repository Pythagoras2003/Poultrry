# Simgci Poultry Farm Management System

A simple PHP farm management system for broilers and egg orders.

## Setup
1. Place the `Simgci` folder in your WAMP `www` directory.
2. Open the project in your browser: `http://localhost/Simgci/`
3. Sign in with the administrator account configured for your installation, or register a customer account.

## Features
- Customer management with contact details
- Broiler batch tracking and start/sell date updates
- Egg collection records every 2 hours
- Order management for broilers and eggs (30-pack crates and singles)
- Order status tracking with customer notifications and stock restoration on cancellation
- Daily sales reports, analytics, financial summary, and progress updates
- Admin expense tracking with date/category filters, CSV export, and daily/monthly net-profit summaries
- Per-product low-stock thresholds with one-time admin alerts that re-arm after replenishment
- Public customer updates and private order-status notifications
- Daily SQLite backups with 30-backup retention and admin-only download/restore

## Notes
- The database uses SQLite at `data/farm.db`
- Stock and prices are managed from Inventory and persist between requests.
- The 60-pack product is archived from active pages; historical records are retained.
- Admins can publish customer updates; customer order submissions create an admin dashboard alert.
- Email alerts are optional. Configure a valid `SIMGCI_ADMIN_EMAIL` environment variable and a working PHP mail transport; in-app admin alerts work without email.
- Daily backups run on the first application request each day. Restore validates the backup and saves a pre-restore safety copy.
- The PHP SQLite3 extension is required for database backup and restore support.

## Netlify migration (in progress)
- The original PHP/SQLite app remains available as a reference; Netlify serves the new Vite frontend from `dist` and serverless functions from `netlify/functions`.
- Connect the GitHub repository to Netlify. Do not use the file-drop deployment for the application: it does not build the frontend or deploy serverless functions.
- Netlify build settings are in `netlify.toml`: build command `npm run build`, publish directory `dist`.
- For local frontend work, run `npm ci` and `npm run dev`. Run `npm run build` to type-check and create the production bundle.
- Add `SUPABASE_URL` and `SUPABASE_ANON_KEY` to Netlify environment variables when the Supabase project is ready. `.env.example` shows the variable names; never commit real values.
- The initial database schema is in `migrations/20261203130000_initial_schema.sql`. For the new Supabase project, run it once in the Supabase SQL Editor. It creates the farm tables, Auth profile hook, row-level security policies, and a database readiness RPC; it does not copy data from the PHP database.
- The legacy username/password accounts are not automatically transferred to Supabase Auth; existing users will need a planned email-based account setup or password-reset process before launch.
- The Netlify app now provides email sign-in/customer registration and admin-only inventory management. `/api/config` returns only the Supabase project URL and a validated `sb_publishable_` key; it never exposes a Supabase secret key.
- Add the Netlify site URL to Supabase Authentication URL Configuration's allowed redirect URLs before enabling email confirmation.
- To bootstrap the first admin, create an account in the app, then promote that account's profile from the Supabase SQL Editor. For example, replace the email below with the account email:
  `UPDATE public.profiles SET role = 'admin' WHERE id = (SELECT id FROM auth.users WHERE lower(email) = lower('you@example.com'));`
- Orders are read-only for customers until the stock-reserving order workflow is implemented. Do not enable customer writes directly in Supabase.
- The health endpoint now calls the database readiness RPC, so a green status confirms the database is responding, not that farm workflows are complete.
- The current Netlify page remains a migration foundation. Inventory, authentication, orders, reports, and other data workflows must be ported and tested before it replaces the PHP app.
- The SQLite database and backup files are intentionally excluded from Git. Do not upload them to Netlify or commit them to the public repository.
