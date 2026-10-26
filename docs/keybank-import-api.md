# KeyBank CSV import API

The backend accepts native KeyBank checking/savings exports with the header
`Date,Amount,Description,Ref.#`, optionally preceded by account metadata. The
generic `merchant,amount,date,category` test layout is not supported. No frontend
or account/balance linking is included.

## Request flow

1. Sign in through `POST /api/login.php` and retain the `PHPSESSID` cookie.
2. Send `GET /api/csrf.php` with that cookie. The response is
   `200 {"csrfToken":"<64 hex characters>"}`. The token is shared by imports and
   Settings within this session; login/logout invalidates it. Fetching a token
   does not connect to the database.
3. Send `POST /api/transaction_import.php` with the same cookie, the token in
   `X-CSRF-Token`, and a `multipart/form-data` body containing one file part named
   `file`. The optional text field `bank` must be `keybank`; omission defaults to
   KeyBank. Do not manually set the multipart boundary when using browser FormData.
4. A successful upload returns `201 {"imported":N}`. Read the results through
   `GET /api/transactions.php`. Every successful upload appends again, including
   repeated files and duplicate rows. There is no deduplication or replacement.

The import endpoint is now POST-only: `GET /api/transaction_import.php` returns
`405` with `Allow: POST`. Update existing clients to fetch their token from
`/api/csrf.php`. The shared endpoint accepts GET only and requires authentication;
anonymous token requests receive `401` and cross-site Fetch Metadata requests
receive `403`. Token responses use `Cache-Control: no-store` and `nosniff`.

Shared token issuance and validation live in `backend/auth/csrf.php`. Settings
continues returning `csrfToken` in its GET response for its existing frontend,
using the same session token. Its PATCH handler accepts the token fetched from
`/api/csrf.php`. Other write endpoints are not changed by this extraction.

The original eight manual test scenarios need native KeyBank fixtures and the
token-fetch/header step above. Ordinary purchases now expect `category: "Other"`
because native exports do not supply categories. Renaming a valid file to
`banana.csv` still works. No `Accept` header is required for import JSON responses.

## Responses

| Status | JSON error |
| --- | --- |
| 400 | `{"error":"No file provided."}` |
| 400 | `{"error":"Invalid transaction data: amount"}` |
| 400 | `{"error":"Invalid transaction data: date"}` |
| 400 | `{"error":"Invalid transaction data: merchant"}` for blank/overlong descriptions |
| 400 | `{"error":"Invalid CSV format."}` for malformed, empty, or unsupported CSV |
| 400 | `{"error":"Unsupported bank."}` |
| 400 | `{"error":"Invalid import request."}` for unexpected form fields |
| 400 | `{"error":"Invalid file upload."}` for nested/multiple/failed uploads |
| 400 | `{"error":"File must have a .csv extension."}` |
| 401 | `{"error":"Authentication required."}` |
| 403 | `{"error":"Invalid CSRF token."}` for missing/wrong tokens or cross-site Fetch Metadata |
| 405 | `{"error":"Method not allowed."}`, with `Allow: POST` |
| 413 | `{"error":"Import limit exceeded."}` |
| 415 | `{"error":"Content-Type must be multipart/form-data."}` |
| 503 | `{"error":"Import temporarily unavailable."}` |

Authentication is checked before CSRF or upload validation. Any validation or
database failure leaves existing transactions unchanged and saves none of the
batch. Import responses use JSON, `Cache-Control: no-store`, and
`X-Content-Type-Options: nosniff`. Cross-origin credential access is not enabled.

## Stored values and frontend handoff

Dates become `YYYY-MM-DD`. Original amounts are stored as exact USD decimals,
independent of the user's display-currency preference. KeyBank negative outflows
become positive expenses; unrecognized positive credits become negative refunds.
The trimmed description is copied to `merchant` and `description`, preserving
quotes, punctuation, and internal whitespace. Reference values and account
metadata are discarded. Source is `imported`; card and posted-date fields are null.

Classification is case-insensitive and normalizes whitespace for matching only:

- Descriptions beginning `INTERNET TRF FR DDA` or `INTERNET TRF TO DDA`, and exact
  `APPLECARD GSBANKPAYMENT` / `BEST BUY PAYMENT` descriptions, use `Other` with
  `bank_category: "Payment/Credit"` so backend spending queries exclude them.
- Positive amounts with the word `PAYROLL`, or the exact description
  `INTEREST PAYMENT`, use `Income` and remain positive.
- Everything else uses `Other` and reverses the KeyBank amount sign.

Transaction list/detail responses now add `isSpending`. Income and recognized
transfers/card payments return false; purchases and refunds return true. A
separate frontend implementation should use this flag for spending totals and
render transaction values as text, using `textContent` or context-appropriate
escaping. Raw text is stored as data; importing it does not make HTML safe to
render. Existing frontend totals have not been changed to consume this new flag.

## Limits and deployment

The importer permits 5 MiB per file, 6 MiB per request including multipart
overhead, 10,000 transactions, 64 KiB per logical CSV record, and a native header
within the first 20 records. Descriptions must be 1–255 Unicode characters.
Amounts permit zero, whole numbers, or up to two decimal places, with absolute
value at most `99,999,999.99`. Dates must be real `MM/DD/YYYY` dates. Input must be
UTF-8 (optional BOM), with LF/CRLF endings and valid CSV quoting.

Configure PHP with `upload_max_filesize=5M` and `post_max_size=6M`; give PHP a
writable upload/session directory outside the webroot. The parser also checks
actual bytes, so neither filename nor MIME type establishes validity. Files are
read only from PHP's verified temporary upload and are not retained or executed.
Use `display_errors=Off` and `log_errors=On` in production so PHP-level upload
diagnostics are logged rather than included in the API response.

Existing databases need no migration. Deploy `api/csrf.php`, the shared auth CSRF
helper, and the updated import/Settings handlers together. Refresh client tokens
through the shared endpoint after deployment; old resource-specific tokens are
not accepted. Do not rerun the schema's category backfill to enable imports; it
would overwrite existing categories.

## Automated verification

Run `python3 backend/tests/test_csrf.py`. It requires PHP with `mbstring` and
Python 3, uses a temporary app copy and isolated PHP sessions, and verifies token
issuance, method restrictions, session binding, logout, and rejected imports.
It needs permission to bind a loopback port; no database or configuration changes
are needed.

For end-to-end CSV checks, import
[Task_247.postman_collection.json](../backend/tests/Task_247.postman_collection.json),
set `base_url`, and run the collection in order with cookies enabled. It fetches
the shared token after login. The collection uses the existing `trnscur1` account
(`transactions_password` defaults to `tester`) in USD and expects
`KB_TestValid3.csv`, `KB_TestInvalid.csv`, and `TestEmpty.csv` in Postman's working
directory. It adds three transactions per run and verifies that rejected imports
do not change the transaction count.
