# Live Chrome regression

Run these checks against a fresh, isolated MySQL schema. The fixture creates synthetic accounts and an available vehicle with a daily rental package. Chrome uses a separate temporary profile for each account. Failed runs save screenshots under the printed evidence directory.

From `backend-api`, provision the schema and credentials file in PowerShell.

```powershell
$schema = 'intelliride_qa_' + [guid]::NewGuid().ToString('N').Substring(0, 12)
$accounts = Join-Path ([IO.Path]::GetTempPath()) "$schema-accounts.json"
php tests/Manual/provision-browser-qa.php $schema $accounts
$env:DB_DATABASE = $schema
$env:DB_URL = '(null)'
$env:SMS_ENABLED = 'false'
php artisan serve --host=localhost --port=8001 --no-reload
```

From `frontend` in a second terminal, start the QA frontend.

```powershell
$env:VITE_API_BASE_URL = 'http://localhost:8001'
node node_modules/vite/bin/vite.js --host localhost --port 5173 --strictPort
```

With the regular frontend running at `http://localhost:3000` for the public landing check, run the following from `frontend` in a third terminal. Set `INTELLIRIDE_QA_ACCOUNTS` to the file created above.

```powershell
$env:INTELLIRIDE_QA_ACCOUNTS = 'C:\path\to\the\synthetic-accounts.json'
node tests/e2e/workspace.mjs
node tests/e2e/rental.mjs
```

The rental scenario uses the permitted 30-minute early pickup window and the Asia/Colombo clock. Set `INTELLIRIDE_QA_AI=1` to include one request to the configured AI provider. Set `CHROME_PATH` if Chrome is installed outside the standard Windows location.
