# Computing programme code verification — 18 December 2026

Only the following exact pairs are approved for this migration. CDCS is the requested InternPilih canonical notation; UiTM currently publishes both forms, and its HEA register still labels CS as active. This is not a claim of a universal official renaming date. Programme names, campus offerings and subject codes are unchanged.

| Existing | Canonical | Official source |
|---|---|---|
| CS110 | CDCS110 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/86) |
| CS111 | CDCS111 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/86) |
| CS112 | CDCS112 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/86) |
| CS143 | CDCS143 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/86) |
| CS230 | CDCS230 | [UiTM source](https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7) |
| CS240 | CDCS240 | [UiTM source](https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7) |
| CS241 | CDCS241 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/41) |
| CS242 | CDCS242 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/41) |
| CS245 | CDCS245 | [UiTM source](https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7) |
| CS246 | CDCS246 | [UiTM source](https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7) |
| CS248 | CDCS248 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/41) |
| CS249 | CDCS249 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/41) |
| CS251 | CDCS251 | [UiTM source](https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7) |
| CS253 | CDCS253 | [UiTM source](https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7) |
| CS255 | CDCS255 | [UiTM source](https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7) |
| CS259 | CDCS259 | [UiTM source](https://news.uitm.edu.my/2026/07/program-sulam-smartlearn-ai-marketing-perkasa-literasi-ai-komuniti-kampung-budiman/) |
| CS264 | CDCS264 | [UiTM source](https://iceps.uitm.edu.my/images/iceps/annex-certificate/annex_kit_07012025.pdf#page=7) |
| CS266 | CDCS266 | [UiTM source](https://news.uitm.edu.my/2025/05/perbincangan-meja-bulat-bersama-akademia-dan-industri-perkukuh-program-sistem-maklumat/) |
| CS267 | CDCS267 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/41) |
| CS270 | CDCS270 | [UiTM source](https://terengganu.uitm.edu.my/index.php/en/component/sppagebuilder/?id=698&view=page) |
| CS290 | CDCS290 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/41) |
| CS291 | CDCS291 | [UiTM source](https://a.uitm.edu.my/SubjectGroup/show/41) |

## Exceptions: unchanged, not guessed

CS243, CS244, CS247, CS250, CS261 and CS262: no reliable corresponding same-number CDCS programme was established from official sources. Do not infer mappings from similar names. HEA lists CS243 alongside CS259 and CS246 alongside CS266, but that does not authorize merging distinct catalogue records or changing programme names. CDCS246 itself is documented in the iCEPS programme column.

The pre-existing five CS230 campus/intake review flags remain unresolved (see CS230_REVIEW.md). Prefix compatibility with CDCS230 does not establish CS230/CS250 equivalence or a student's intake eligibility.

[HEA register](https://hea.uitm.edu.my/index.php/academic/program-pelaksana-pu) provides additional programme-name/code cross-checks. Original supplied CSV evidence is retained in Git history; current CSV programme-code cells use the verified canonical codes. Historical applied SQL remains historical; run the new migration after historical imports, and do not replay imports over production.

## Migration and release order

Deploy compatible PHP first: either notation resolves to the existing database key, preferring CDCS when present. Then atomically copy programme parents with every non-code field unchanged, move six FK references, update optional coordinator JSON selections and exact opportunity code labels, add legacy code aliases and remove old parent keys. Existing names/IDs/coordinator/supervisor relationships, accounts, offers and history remain. Locks time out rather than wait indefinitely; uniqueness/dependency conflicts abort the transaction. Migration is repeat-safe. No direct Auth/Storage changes, schema, ACL or policies change.

For an upgrade, apply this code migration before importing current canonical CSV rows. For a fresh installation assembled from historical SQL, finish historical imports first, apply this migration, then use current canonical CSV inputs. Do not mix old/new parent sets or replay historical imports afterward: ambiguous duplicate parents intentionally block migration rather than merge records. The catalogue generator remains an administrative tool, not an instruction to replay all historical migrations on production.

## Isolated verification

Ten focused workflow groups passed against a new loopback-only PostgreSQL fixture: deployment-before-migration compatibility for all 22 pairs; migration/repeatability and non-code preservation; six exceptions/course/other-faculty negatives; actual PHP registration across Arau, Tapah and Jasin; existing password login; coordinator/supervisor scope; optional staff programme selection compatibility; opportunity labels; desktop/mobile searchable dropdowns and coordinator report cards; no production providers. Google verification was mocked only in this isolated fixture and is not evidence of real Google OAuth.

Additional focused checks passed for existing opportunity labels, ordered coordinator JSON selections, uniqueness-conflict rollback, duplicate-parent rollback and exact extra-fixture removal. CSC402 and BA270 remain unchanged. The current catalogue generator passed with 435 input rows. Production verification and exact release identifiers are recorded separately in the deployment handover.
