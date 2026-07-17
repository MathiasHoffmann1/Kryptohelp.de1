# Crypto Wallet Source Analysis Artifact

Date: 2026-05-20

## What Was Reworked

- The desktop dashboard crypto picture was removed from the live market card. The right-side panel is now the chart itself, with BTC/EUR price, 24h movement, customer name, total EUR wallet value, and BTC/ETH balances.
- WebTrader now reads the active customer from `cryptovault_session` and `cryptovault_db`.
- WebTrader manual trades now update the active customer BTC balance and append a transaction in the shared local database.
- WebTrader bot trades now write profit/loss back to the same wallet as BTC-equivalent changes, append a transaction, and save bot equity history.
- The WebTrader chart now receives bot equity data and overlays an equity/profit line when the bot is running and producing trades.
- The main wallet app now listens for shared database updates and refreshes the current user from `cryptovault_db`.

## Source Inventory

- Main wallet app: `src/App.jsx`, `src/components/*.jsx`, `src/index.css`
- Admin: `src/components/AdminPanel.jsx`, plus redirect pages in `admin/index.html` and `public/admin/index.html`
- Data seed: `public/data/db.json`
- Embedded WebTrader: `webtrader/src/App.tsx`, `webtrader/src/components/*`, `webtrader/src/hooks/*`
- Static/generated assets: `src/assets/*`, `public/*`

## Junk / Risky Code Found

1. `src/components/AdminPanel.jsx` and `src/components/Dashboard.jsx` are very large files.
   - `AdminPanel.jsx` is over 60 KB.
   - `Dashboard.jsx` is over 60 KB.
   - These should be split into smaller feature modules: bank approvals, live chat, wallet actions, history, and dashboard home.

2. Database access is duplicated in many places.
   - `cryptovault_db` is read/written directly in `App.jsx`, `AdminPanel.jsx`, `Dashboard.jsx`, `SendModal.jsx`, and `webtrader/src/App.tsx`.
   - A shared database helper should own `readDb`, `saveDb`, `getSessionUser`, and `updateUser`.

3. `public/data/db.json` is only a seed file.
   - Browser code cannot permanently write back to this file.
   - Current persistence is localStorage, so it behaves like a local demo database, not a server database.
   - A real backend API is needed for production approvals, bank credentials, and trading history.

4. Sensitive data is stored client-side.
   - Bank passwords are stored in browser localStorage.
   - This is not safe for production.
   - These should be encrypted and stored server-side with strict admin permissions.

5. Encoding issues remain in some files.
   - There are visible mojibake strings such as `WÃ¤hlen`, `GebÃ¼hr`, and older `â‚¬` style artifacts.
   - Files should be normalized to UTF-8 and the affected German labels should be cleaned.

6. Unused/default assets remain.
   - `src/assets/react.svg`
   - `src/assets/vite.svg`
   - Possibly `src/assets/hero.png`
   - These should be deleted if no longer used.

7. There are two apps with separate package files.
   - Root app uses React 19.
   - `webtrader/` declares React 18.
   - Vite dedupe currently prevents runtime hook conflicts, but the dependencies should be unified later.

8. WebTrader market data uses Binance directly from the browser.
   - Good for demo use, but a production app should proxy/normalize market data through a backend service.
   - This also makes fallback simulation necessary when Binance blocks or fails.

9. Trading logic is still simulated.
   - Bot profit/loss is randomized.
   - Manual trades update local balances but are not real exchange orders.
   - UI should clearly separate demo trading from real execution unless a real broker/exchange API is added.

10. Admin auth is front-end only.
    - The password gate protects the UI, not the data.
    - Anyone with browser devtools can inspect localStorage.
    - Production admin auth needs server-side sessions.

## Improvement Possibilities

1. Add a real backend.
   - Use an API for users, approvals, bank requests, wallet balances, and WebTrader history.
   - Replace direct localStorage writes with API calls.

2. Introduce a shared data layer.
   - Example modules:
     - `src/lib/db.js`
     - `src/lib/session.js`
     - `src/lib/prices.js`
     - `src/lib/transactions.js`

3. Split dashboard features.
   - Suggested components:
     - `DashboardHome.jsx`
     - `WalletActions.jsx`
     - `MarketWidget.jsx`
     - `TransactionHistory.jsx`
     - `BankTransferModal.jsx`

4. Split admin features.
   - Suggested components:
     - `AdminAuth.jsx`
     - `UserTable.jsx`
     - `ApprovalQueue.jsx`
     - `BankApprovals.jsx`
     - `ChatConsole.jsx`

5. Normalize money handling.
   - Store all money as integer cents or fixed decimal strings.
   - Avoid repeated floating point calculations for wallet balances and fees.

6. Add a proper EUR/cash wallet model.
   - Current wallet has BTC and ETH.
   - WebTrader uses total crypto value as EUR buying power, which is acceptable for a demo but not financially correct.
   - Add `cash: { EUR: { balance } }` or a dedicated `fiatWallets` object.

7. Add automated tests.
   - Login/session restore
   - Admin approval flows
   - Send request approval
   - WebTrader balance sync
   - Bot equity curve persistence

8. Add schema validation.
   - Validate `db.json` and localStorage data before using it.
   - Use one migration/normalization path for new fields like `webtrader`.

9. Clean CSS structure.
   - `src/index.css` is over 70 KB.
   - Split into app shell, wallet, admin, modal, dashboard, and desktop-view CSS modules.

10. Improve production security.
    - Do not store bank passwords in localStorage.
    - Add file upload storage, audit logs, admin roles, and server-side authorization.

## Verification Completed

- `npm.cmd run build` passed.
- `npm.cmd run lint` passed.
- `http://localhost:5173/webtreader/` rendered successfully with the WebTrader chart.
