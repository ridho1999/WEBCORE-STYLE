# Changelog

## [Unreleased]

## [v1.5.0] - 2026-12-30

v1.5.0: Bank NTT Reference-Table Catalog

Adds 9 thin ModuleContract wrappers for Ref catalogs whose Eloquent models
already existed but had no managed CRUD screen yet (surfaced while mapping
Bank NTT's on-prem menu list to this package's module catalog): bank,
ticket, ticket_type, retribusi_general, retribusi_general_type,
feebased_product, park_membership, toko, waste_member.

Also fixes a CrudActionService bug affecting any module whose model's
primary key column isn't literally named 'id' (e.g. BankModule's
bank_code): the unique-validation ignore clause now targets the module's
real key column instead of defaulting to 'id'.

- feat: friendly Indonesian error pages + real compiled Tailwind CSS
- style: polish all Livewire fragments with consistent Tailwind card/form styling
- feat: shared Tailwind-styled layout (topbar+sidebar+card), replacing bare HTML shell
- feat: bulk-query helpers + ModuleNavigationBuilder for sidebar nav
- Add Livewire dashboards + CSV export routing for Samsat subsystem
- Samsat security hardening, SlipDeposit tab-view, CSV export
- Samsat fund remittance distribution engine (tax reconciliation subsystem, part 1)
- Add Report/Summary group 17: LaporanInventoryReport
- Add Report/Summary group 16: Monitoring (2 modules)
- Add Report/Summary group 15: tblCabangRanking (1 module)
- Add Report/Summary group 14: event/responsecode (1 module)
- Add Report/Summary group 13: laporan_samsat/tax_transaction (2 modules)
- Add Report/Summary group 12: pos_reward (3 modules)
- Add Report/Summary group 11: ticket_transaction (2 modules)
- Add Report/Summary group 10: hunian_transaksi (2 modules)
- Add Report/Summary group 9: waste_transaction/waste_billing (3 modules)
- Add Report/Summary group 8: general_retribusi_transaction (4 modules)
- Add Report/Summary group 7: epajak_transaction (2 modules)
- Add Report/Summary group 6: park_transaction (3 modules)
- Add Report/Summary group 5: pasar_transaction/pasar_billing (3 modules)
- Add Report/Summary group 4: purchase_transaction (2 modules)
- Add Report/Summary group 3: pin_transaction (2 modules)
- Add Report/Summary group 2: transfer_transaction (7 modules)
- Selesaikan grup "transaction" tier Report & Summary (3 modul tersisa)
- Buka kembali tier Report & Summary: fondasi tabel transaksi + TransactionReportModule
- Add status/decision record for Ref, Config, Monitoring, Report tiers
- Add AuditTrailModule (Config tier, read-only report)
- Add LimitLakupandaiModule (Config tier, first of 6)
- Add Ref-tier Batch D: FK-dependent catalog modules
- Add Ref-tier Batch C: richer standalone catalog modules
- Add Ref-tier Batch B: name/keterangan + is_active catalog modules
- Add Ref-tier Batch A: five simple name+value catalog modules
- Add UserModule: fifth business module, staff accounts
- Add RoleModule: fourth business module, role catalog
- Add BrandModule: third business module for device_brands
- fix review finding I6: re-check feature/permission access on every data-loading path, not just mount()
- fix review finding I5: clearing a form field stores NULL, not an empty string
- fix review finding I4: strip empty filter values before applying, in both ModuleFilterBar and ModuleTable
- fix review findings I2/I3: render validation errors, fix addError() key mismatch, add blank select option
- fix review finding C5: route:cache crashes because the route closure captures $this
- fix review finding C3: lock moduleKey/bankCode/role/editingId against client overrides
- fix review findings C2/I7: register Livewire component aliases, wrap module page in a real HTML shell
- fix review finding C4: Edit button dispatched invalid JS, missing object-literal braces
- fix review findings C1/I1: add date_range field partial, seed device feature+permission in unlink tests
- register production /modules/{key} route for every registered module, retire test-only route
- wire ModuleTable to filters, refresh, create button and custom action dropdown
- add ModuleFilterBar Livewire component
- add ModuleForm Livewire component for create/edit, fix device_brand_id to nullable
- normalize select source shape and let field partials accept an explicit binding path
- fix CrudActionService unique validation excluding the record being updated
- add DeviceModule as MASTER's second business module, register it in Registry
- add Device and DeviceBrand models
- docs: add design spec and implementation plan for DeviceModule + Livewire form/filter/action wiring
- feat: wire CrashReporterContract into automatic exception reporting

## [v1.3.0] - 2026-12-23

v1.3.0: Patch & Deployment

Adds master:patch-check and master:patch-apply for applying on-prem MASTER
patches safely: manifest/version verification, path-traversal and checksum
protection, a shared continuous lock around the whole apply-or-rollback
operation, honest success/failure reporting, and a dump/restore contract
that treats tables, views, triggers, routines and events as one unit —
failing closed (refusing) rather than silently losing data whenever a
privilege or a stale/ambiguous signal can't be confirmed safe.

Companion to portal-provisioning's patch:create / PatchBuildService, which
builds the patches this version applies.

## [v1.2.0] - 2026-12-23

v1.2.0: On-Prem Encryption & Observability

Adds a pluggable CrashReporterContract (LogCrashReporter default) and
master:backup-database / master:backup-restore artisan commands for the
tenant database, with non-blocking file locking against concurrent
backup/restore, gunzip integrity verification before any restore,
--single-transaction --quick on backup dumps, port/socket-aware
mysqldump/mysql invocation, full stderr logging on every failure, and
0700/0600 permissions on backup directories and files.

No paid tools or third-party SDKs were added; CrashReporterContract ships
with documentation for manual Sentry wiring if the operator chooses it.

## [v1.1.0] - 2026-12-23

v1.1.0: Feature Activation & Status Reporting (MASTER side)

Adds master:report-status (self-registered on the Scheduler, reports enabled
feature flags + master package version to Portal-Provisioning) and
master:set-feature (toggle a module's tenant_feature_flags row, triggers an
immediate status report on activation).

122/122 tests green (tests/contract/ excluded, pre-existing unrelated issue).
Fast-forwarded onto main from branch 2026-12-22-feature-activation-status-reporting.

## [v1.0.0] - 2026-12-22

feat: add ModuleCatalog for enumerating registered modules (Portal-Provisioning prerequisite)
