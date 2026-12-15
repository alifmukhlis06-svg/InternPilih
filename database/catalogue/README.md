# Registration catalogue — local test package

Source CSVs are byte-identical copies of the three user-supplied files:

- `registration-programmes.csv`: 75 unique campus–programme pairs, 13 campuses, including all 28 audited Arau codes.
- `campus-directory.csv`: 34 directory entries. Directory presence alone never establishes a programme offering.
- `arau-audit.csv`: the supplied 28-programme Arau audit; supplies canonical Malay faculty labels while the rebuilt catalogue supplies display names.

Five CS230 rows retain `Review published campus count`. See [CS230_REVIEW.md](CS230_REVIEW.md). CS230 and CS250 are not aliases.

`import-local.php` is CLI-only and deliberately accepts only `127.0.0.1:55445`, database `internpilih_catalogue_20261215`. It never loads runtime/production configuration. It validates source hosts, programme metadata, scope, duplicates and all 28 Arau codes, then transactionally rebuilds only the disposable database's active offerings. A complete exact-pair comparison follows the import. Existing canonical programme names are retained on conflict; catalogue display names are refreshed. Reviewed-only campus aliases are not automatically accepted.

This replaces the supplied patch's 27-row additive SQL delta for local rebuilding: that delta assumes two older catalogue imports already exist and is insufficient for a fresh exact 75-pair fixture. Historical SQL files were preserved. No production migration or production-ready import command is provided.

Local schema/test scaffolding is under `.local-staging/catalogue-20261215`; reproducible application tests and evidence are under `FYP_Documentation/07_Frontend_Audit/catalogue-20261215`. It uses synthetic session identities and accounts in a new isolated PostgreSQL container, with providers disabled. No existing project database, `InternPilih-Copy`, real accounts or internship records were used.
