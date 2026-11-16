# Transaction import fixtures

## Capital One

The backend accepts these Capital One exports through
`POST /api/transaction_import.php`. Send the session cookie, a fresh token from
`GET /api/csrf.php` in `X-CSRF-Token`, and multipart fields `bank=capital_one` and
`file`. Card purchase categories use the existing database `category_map`; income
and excluded payments retain their parser classification. KeyBank remains the
default when `bank` is omitted.

All Capital One fixtures use synthetic data. The original private exports are not
included. Use the files from this directory when selecting uploads in Postman or
the browser. The canonical filenames use `capital_one`, correcting the
`captial_one_credit_card.csv` typo in the original user-story steps.

| File | Data rows | Purpose |
| --- | ---: | --- |
| [capital_one_credit_card_anonymized.csv](capital_one_credit_card_anonymized.csv) | 21 | Native card-export shape: 18 debits and 3 credits |
| [capital_one_checking_anonymized.csv](capital_one_checking_anonymized.csv) | 3 | Native checking-export shape: 1 interest credit and 2 payment debits |
| [capital_one_credit_card.csv](capital_one_credit_card.csv) | 4 | Credit-card user-story and API acceptance examples |
| [capital_one_checking.csv](capital_one_checking.csv) | 4 | Checking user-story and API acceptance examples |
| [capital_one_invalid.csv](capital_one_invalid.csv) | 2 attempted | Valid first row followed by a row with a missing column |

### Native layouts and anonymization

The card header is exactly:

```csv
Transaction Date,Posted Date,Card No.,Description,Category,Debit,Credit
```

The checking header is exactly:

```csv
Account Number,Transaction Description,Transaction Date,Transaction Type,Transaction Amount,Balance
```

The `_anonymized` files preserve the original column names/order, transaction
counts, row order, date formats, repeated transaction-date groups, per-row empty
fields, bank categories, and debit/credit patterns. Dates, amounts, balances, account/card
identifiers, and identifying merchant descriptions/references have been replaced.
Card identifiers use the synthetic value `4242`; checking account identifiers use
`9001`. No personal paths or original filenames are required to use these files.

Generic bank descriptions remain where they exercise classification:
`CAPITAL ONE MOBILE PYMT`, `CREDIT-CASH BACK REWARD`, `Monthly Interest Paid`, and
`Withdrawal from CAPITAL ONE MOBILE PMT`. Card dates retain `YYYY-MM-DD`; checking
dates retain `MM/DD/YY`. The anonymized card file also retains the export's trailing
blank record. Checking balances are synthetic, internally consistent examples;
the importer will discard them and the checking account identifier.

The four-row acceptance files are separate synthetic examples using those same
native headers. They intentionally reproduce the merchant names, dates, and
amounts from the user stories. `ATM WITHDRAWAL - CHASE BRANCH` remains the merchant
description requested by the checking test; the selected bank is still Capital
One and the request field is `bank=capital_one`.

### Expected acceptance results

With USD selected as the test user's display currency, each valid four-row upload
must return `201 {"imported":4}`. Fetch the imported rows through
`GET /api/transactions.php`; its public date field is `date`, not
`transaction_date`. Amounts below are the expected decimal strings returned by
that API. Dates come from the transaction-date column, not the posted-date column.

For `capital_one_credit_card.csv`:

| Merchant | date | amount | category | isSpending |
| --- | --- | ---: | --- | --- |
| TRADER JOE'S #524 | 2026-10-18 | 45.20 | Groceries | true |
| CHEVRON GAS STATION | 2026-10-17 | 32.50 | Transport | true |
| STARBUCKS COFFEE | 2026-10-12 | 6.75 | Eating out | true |
| CAPITAL ONE MOBILE PYMT | 2026-10-10 | -100.00 | Other | false |

Purchase categories follow the existing `category_map` seed values. The fourth
row is a synthetic payment that makes the imported count exactly four and checks
that a card credit is negative and excluded from spending.

For `capital_one_checking.csv`:

| Merchant | date | amount | category | isSpending |
| --- | --- | ---: | --- | --- |
| WEGMANS AMHERST NY | 2026-10-20 | 64.12 | Other | true |
| TARGET STORE 0824 | 2026-10-18 | 38.50 | Other | true |
| PAYROLL DIRECT DEPOSIT | 2026-10-15 | 1200.00 | Income | false |
| ATM WITHDRAWAL - CHASE BRANCH | 2026-10-12 | 60.00 | Other | true |

The anonymized card export must import 21 rows. Its two payments and cash-back
reward use `Payment/Credit`, become negative amounts, and are all excluded from
spending under the existing application convention. The anonymized checking
export must import 3 rows: positive interest income of `0.35` and excluded payment
debits of `250.00` and `125.00`.

The invalid fixture has a seven-column header and valid first transaction, but
its second transaction contains only six columns: the trailing empty Credit
field is missing. It must return `400 {"error":"Invalid CSV format."}` and save
neither row. Existing transactions must remain unchanged.

Every successful import appends rows, including repeated uploads. Compare IDs
and counts before and after each request; do not assume the test account starts
empty. Rejected imports must leave both IDs and counts unchanged. These files
also support authentication, CSRF, and cross-account isolation tests.

### Backend verification

From the repository root, run:

```sh
python backend/tests/test_capital_one_import_api.py --db-port 3307
```

Use the port of a local MySQL/MariaDB test server. The suite requires Python 3,
PHP CLI with `pdo_mysql` and `mbstring`, and database privileges to create/drop a
test database and its tables/triggers. It enables `mbstring` for its PHP processes
if the extension is installed but disabled. Set `SLUSHIE_TEST_DB_USER` and
`SLUSHIE_TEST_DB_PASS` if needed; the defaults are `root` and an empty password.

The suite uses a randomly named disposable database, a temporary copy of the app,
and isolated PHP sessions. It never reads the checkout's `config.php` or connects
to a public server. It cleans up its database, PHP server, and temporary files on
completion. Checks cover real multipart uploads, category mapping, owner-only
reads, rejected imports, duplicate uploads, and rollback after an SQL failure on
the second row. Both explicit and default KeyBank uploads are regression-checked.

The parser returns normalized transaction rows with `transaction_date` and
`bank_category`. It assigns `Income` to recognized checking income and otherwise
defaults to `Other`; the insertion step maps card bank categories using the
database within the same transaction as the inserts. Card posted dates/identifiers
may be blank and become null. Checking years use `20YY`, and its account-number/
balance fields are discarded. Invalid
data throws `InvalidArgumentException('Invalid CSV format.', 400)` without returning
a partial batch; size/record/row limits throw `LengthException` with code `413`.
