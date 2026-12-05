# Enhancement evidence index

Evidence for the six ICTHospital enhancements. Every application screenshot was captured from the locally running application (Laravel 12, PHP 8.4.28, MariaDB 11.4.14) using synthetic demonstration data only (`DemoDataSeeder` plus `EnhancementDemoSeeder`). No real patient data, credentials or environment values appear here.

- Capture tool: Playwright (`playwright-core` 1.49.1) driving the locally installed Google Chrome, headless, 1440x900 for staff screens and 1280x860 for the patient portal (one 390x844 mobile capture).
- Each workflow screenshot is the page the application returned after the action was performed for real (booking, feedback, dispensing attempt, deposit, refund and so on). `test-results/screenshot-capture-log.txt` records the URL behind every image.
- Code screenshots (`07-code-evidence`) render the real source files with their true line numbers; `test-results/code-screenshot-sources.txt` maps each image to its file and line range.
- Testing screenshots (`08-testing-evidence`) render the saved command output in `test-results/`, with the command that produced it shown on the first line.

Test names below refer to classes in `tests/Feature/Enhancements/` and `tests/Unit/DateRangeTest.php`.

---

## 1. Patient self-booking

Source: `app/Http/Controllers/Portal/PortalAuthController.php`, `app/Http/Controllers/Portal/PortalBookingController.php`, `app/Services/AppointmentBookingService.php`, `app/Models/PatientAccount.php`, `app/Http/Controllers/OnlineBookingController.php`, `resources/views/portal/*`, `config/auth.php` (patient guard), `app/Providers/AppServiceProvider.php` (rate limiters), `database/migrations/2026_11_28_110000_patient_self_booking.php`

| Screenshot (`screenshots/01-patient-self-booking/`) | What it shows | Related tests (`SelfBookingTest`) |
|---|---|---|
| `01-portal-find-a-doctor.png` | Public portal listing only doctors with weekly slots; no doctor contact details exposed | `test_the_portal_lists_only_bookable_doctors_without_private_contact_details` |
| `02-portal-doctor-search-by-department.png` | Department filter on the doctor list | same |
| `03-portal-patient-registration-form.png` | Patient registration form with consent and hidden anti-bot field | `test_a_new_patient_can_register_and_gets_a_hospital_record` |
| `04-portal-registration-validation-errors.png` | Server-side validation messages (browser validation disabled for the capture) | `test_registration_validates_input_and_rejects_bots` |
| `05a-portal-doctor-availability-slot-selected.png` | Free slots for a doctor and day, one selected | `test_only_genuinely_free_slots_are_offered` |
| `05b-portal-duplicate-same-day-booking-refused.png` | Second booking with the same doctor on the same day refused | `test_duplicate_bookings_by_the_same_patient_are_prevented` |
| `05c-portal-doctor-availability-next-day.png` | Slots on the next day | `test_only_genuinely_free_slots_are_offered` |
| `06-portal-booking-confirmation-reference.png` | Booking confirmation with booking reference and appointment details | `test_a_patient_can_book_an_available_slot_and_gets_a_reference` |
| `07-portal-my-upcoming-and-previous-appointments.png` | Patient's upcoming and previous appointments | `test_patients_see_upcoming_and_previous_appointments` |
| `08-portal-taken-slot-refused-by-server.png` | Another patient forging a request for the slot just taken: refused by the server, slot absent from the list | `test_a_slot_taken_by_another_patient_cannot_be_double_booked`, `test_back_to_back_requests_for_the_same_slot_yield_one_booking` |
| `09-portal-mobile-booking-view.png` | Responsive portal at phone width | n/a (visual) |
| `10-portal-appointment-cancel-and-reschedule-options.png` | Cancel and move options shown while the policy allows | `test_cancellation_follows_the_policy_and_frees_the_slot` |
| `11-portal-reschedule-pick-new-time.png` | Reschedule mode on the slot picker | `test_rescheduling_moves_the_booking_and_is_limited` |
| `12-portal-rescheduled-confirmation.png` | Appointment moved; reschedule count shown | same |
| `13-staff-day-view-online-bookings-filter.png` | Staff day view filtered to online bookings, with Online badge and reference | `test_online_bookings_are_visible_to_staff_with_a_source_filter` |
| `14-admin-online-booking-policy.png` | Configurable policy (notice, cut-offs, reschedule limit, bookings per patient) and recent online bookings | `test_the_limit_on_upcoming_bookings_is_enforced`, `test_switching_online_booking_off_blocks_new_bookings`, `test_cancellation_is_refused_inside_the_cut_off` |

Other related tests: `test_an_existing_patient_can_link_only_with_matching_details`, `test_patient_login_and_logout`, `test_booking_requires_a_signed_in_patient`, `test_staff_session_does_not_grant_portal_access`, `test_invalid_and_unavailable_slots_are_refused`, `test_minimum_notice_hides_slots_that_start_too_soon`, `test_a_patient_cannot_see_or_change_another_patients_appointment`, `test_rescheduling_to_an_occupied_slot_is_refused`.

Concurrency on a real database: `test-results/12-mariadb-concurrency-check.txt` (screenshot `08-testing-evidence/12-mariadb-concurrency-race-results.png`): six processes racing for one slot on MariaDB give exactly one booking.

---

## 2. Appointment reminder system

Source: `app/Console/Commands/AppointmentReminder.php` (existing command, reworked), `app/Services/Notifications/AppointmentNotifier.php`, `app/Services/Notifications/IctcoreSmsGateway.php`, `app/Services/Notifications/MailGateway.php`, `app/Jobs/SendAppointmentNotification.php`, `app/Models/AppointmentNotification.php`, `app/Http/Controllers/NotificationController.php`, `routes/console.php` (scheduler), `database/migrations/2026_11_28_120000_create_appointment_notification_table.php`

| Screenshot (`screenshots/02-appointment-reminders/`) | What it shows | Related tests (`AppointmentReminderTest`) |
|---|---|---|
| `01-reminder-configuration.png` | Enable/disable, intervals (24h, 12h, 2h), channels with provider status, retry settings | `test_admins_can_configure_reminders_with_validation`, `test_intervals_are_configurable`, `test_switching_reminders_off_queues_nothing` |
| `02-reminder-job-run-output.png` | Output of running the reminder job from the screen | `test_the_command_sends_once_per_interval_and_is_safe_to_rerun` |
| `03-notification-delivery-history.png` | Delivery history with status, attempts, masked recipient | `test_notification_history_shows_status_and_is_permission_gated` |
| `04-failed-notifications-provider-not-configured.png` | SMS recorded as failed with the configuration reason and retry time, never as sent | `test_sms_without_a_configured_provider_is_failed_and_never_reported_as_sent`, `test_failures_are_recorded_and_retried_up_to_the_limit` |
| `05-email-logged-only-not-claimed-delivered.png` | Email on the `log` mail transport recorded as "Logged only", not delivered | `test_email_on_the_log_transport_is_recorded_as_logged_only` |
| `06-appointment-notification-trail.png` | Per-appointment notification trail on the staff appointment page | `test_confirmation_is_sent_when_staff_book_an_appointment` |

Other related tests: `test_the_due_interval_is_the_nearest_one_not_yet_passed`, `test_the_database_refuses_a_duplicate_notification_row`, `test_cancelled_appointments_are_not_reminded_and_pending_reminders_are_cancelled`, `test_a_rescheduled_appointment_gets_a_reminder_for_its_new_time`, `test_a_stale_reminder_is_not_delivered_after_the_appointment_moves`, `test_email_on_a_real_transport_is_sent`, `test_patients_without_contact_details_are_skipped`.

Command evidence: `test-results/10-reminder-command-output.txt`, `test-results/08-scheduler-list.txt`.

**Limitation:** no SMS provider (ICTCore) or real mail server was available, so no message in the demo was actually delivered. SMS attempts are recorded as failed with "SMS provider is not configured"; email is recorded as "Logged only". The successful-delivery path is covered by automated tests (a test gateway, and `Mail::fake()` with an SMTP mailer).

---

## 3. Patient feedback and ratings

Source: `app/Services/FeedbackService.php`, `app/Http/Controllers/Portal/PortalFeedbackController.php`, `app/Http/Controllers/FeedbackController.php`, `app/Models/PatientFeedback.php`, `resources/views/portal/feedback.blade.php`, `resources/views/app/feedback/*`, `database/migrations/2026_11_28_130000_create_patient_feedback_table.php`

| Screenshot (`screenshots/03-patient-feedback/`) | What it shows | Related tests (`PatientFeedbackTest`) |
|---|---|---|
| `01-portal-patient-rating-form.png` | Star ratings (overall, doctor, staff, waiting time) and comments for a completed visit | `test_a_patient_can_rate_a_completed_visit` |
| `02-feedback-rating-required-server-validation.png` | Server refuses a submission without an overall rating | `test_ratings_are_validated_on_the_server` |
| `03-feedback-submission-confirmation.png` | Submission confirmation and the patient's own feedback | `test_a_patient_can_rate_a_completed_visit` |
| `04-feedback-management-dashboard.png` | Management screen: filters, averages, responses | `test_staff_need_permission_to_read_feedback_and_can_filter_it` |
| `05-rating-distribution-and-trend.png` | Rating distribution and weekly satisfaction trend | same |
| `06-doctor-and-department-summaries.png` | Doctor-wise and department-wise summaries | same |
| `07-negative-feedback-needing-attention.png` | Negative feedback flagged for attention | `test_low_ratings_are_flagged_for_attention` |
| `08-feedback-moderation-form.png` | Moderation note and hide option | `test_moderation_marks_reviewed_and_can_hide_from_averages` |
| `09-feedback-marked-reviewed.png` | Feedback marked reviewed with reviewer and time | same |

Other related tests: `test_feedback_can_only_be_given_once_per_visit`, `test_incomplete_and_old_visits_are_not_eligible`, `test_a_patient_cannot_rate_someone_elses_visit`, `test_feedback_exports_to_csv`.

---

## 4. Medicine expiry and low-stock alerts

Source: `app/Services/PharmacyStock.php` (batches, FEFO, adjustments), `app/Services/PharmacyAlerts.php`, `app/Console/Commands/PharmacyAlertScan.php`, `app/Http/Controllers/PharmacyController.php` (dispensing integration), `app/Http/Controllers/MedicineBatchController.php`, `app/Http/Controllers/PharmacyAlertController.php`, `app/Http/Controllers/MedicineController.php`, `app/Models/{MedicineBatch,StockMovement,PharmacyAlert,PharmacySaleItemBatch,Medicine}.php`, `database/migrations/2026_11_28_140000_pharmacy_batches_and_alerts.php`

| Screenshot (`screenshots/04-medicine-alerts/`) | What it shows | Related tests (`PharmacyBatchAlertTest`) |
|---|---|---|
| `01-pharmacy-inventory-usable-stock.png` | Catalogue with usable vs minimum stock, expired units and reorder flags | `test_pharmacy_screens_render_with_live_data` |
| `02-pharmacy-alert-dashboard.png` | Alert dashboard with expired, expiring and low-stock counts and actions | same |
| `03-expired-medicine-alerts.png` | Expired-stock alerts | `test_expiry_alerts_follow_the_warning_period_and_are_not_duplicated` |
| `04-expiring-soon-alerts.png` | Expiring-soon alerts within the configured warning period | same |
| `05-low-stock-alerts.png` | Low-stock alerts showing current and minimum quantity | `test_low_stock_alerts_are_raised_and_resolved_automatically` |
| `06-medicine-batch-information.png` | Batches with manufacture/expiry dates, quantities, receive form and movements | `test_receiving_a_batch_adds_stock_and_records_the_movement` |
| `07-medicines-grouped-by-expiry-status.png` | Batches grouped as expired / expiring / in date / no expiry | `test_pharmacy_screens_render_with_live_data` |
| `08-dispensing-form-shows-usable-and-expired.png` | Dispensing dropdown showing usable and expired units | `test_only_in_date_units_count_towards_a_sale` |
| `09-expired-medicine-dispensing-blocked.png` | Sale of a medicine whose only stock is expired is refused | `test_expired_stock_is_never_dispensed` |
| `10-alert-acknowledged.png` | Alert acknowledged with a note; stays listed until the condition clears | `test_acknowledged_alerts_stay_acknowledged_until_the_condition_clears` |
| `11-expired-batch-written-off-as-wastage.png` | Expired batch written off as wastage | `test_writing_off_an_expired_batch_records_wastage_and_clears_the_alert` |
| `12-inventory-adjustment-history.png` | Stock movement history (receipts, dispensing, wastage, adjustments) | `test_dispensing_takes_the_earliest_expiring_batch_first`, `test_reversing_a_sale_returns_units_to_the_same_batches` |
| `13-pharmacy-stock-report.png` | Stock report with replenishment status (CSV export available) | `test_pharmacy_screens_render_with_live_data` |

Other related tests: `test_a_new_medicine_with_stock_gets_an_opening_batch`, `test_adjustments_cannot_make_stock_negative_or_write_off_upwards`, `test_stock_adjustment_requires_its_own_permission`, `test_editing_a_medicine_cannot_overwrite_batch_tracked_stock`.

Command evidence: `test-results/11-pharmacy-alert-command-output.txt`. Concurrency: racing sales of the last units on MariaDB never take stock below zero (`test-results/12-mariadb-concurrency-check.txt`).

---

## 5. Patient deposit management

Source: `app/Services/DepositLedger.php`, `app/Http/Controllers/DepositController.php`, `app/Models/{PatientDeposit,PatientDepositTransaction}.php`, `app/Support/PaymentModes.php` and `app/Http/Controllers/CashController.php` (deposit settlements kept out of drawer cash), `resources/views/app/deposits/*`, `resources/views/app/invoices/show.blade.php`, `database/migrations/2026_11_28_150000_patient_deposit_ledger.php` (extends the existing `patient_deposit` table)

| Screenshot (`screenshots/05-patient-deposits/`) | What it shows | Related tests (`PatientDepositTest`) |
|---|---|---|
| `01-deposit-registration-form.png` | Recording a deposit: patient, amount, payment mode, references | `test_recording_a_deposit_creates_a_reference_receipt_and_ledger_entry` |
| `02-deposit-recorded-with-reference-and-ledger.png` | Deposit with unique reference and ledger entries | same |
| `03-deposit-receipt.png` | Printable deposit receipt | same |
| `04-deposit-management-list.png` | Deposit list with search, date, mode and balance filters | `test_deposit_screens_and_reports_render_and_filter` |
| `05-deposit-payment-mode-filter.png` | Payment-mode filter | same |
| `06-patient-deposit-statement-and-balance.png` | Patient statement: balance, deposits, unpaid invoices, transaction history | `test_balance_adds_up_across_multiple_deposits` |
| `07-invoice-apply-deposit-form.png` | Applying a deposit from the invoice screen | `test_part_of_a_deposit_can_be_applied_to_an_invoice` |
| `08-deposit-applied-invoice-balance-reduced.png` | Invoice balance reduced by the applied deposit | `test_a_deposit_can_part_pay_an_invoice_and_be_fully_used` |
| `09-refund-above-unused-amount-refused.png` | Refund larger than the unused amount refused | `test_refunds_are_limited_to_the_unused_amount_and_need_a_reason` |
| `10-authorised-refund-recorded.png` | Authorised refund recorded with reason and staff member | same |
| `11-deposit-report.png` | Deposit report: received, applied, refunded, by mode | `test_deposit_screens_and_reports_render_and_filter` |
| `12-patient-record-deposit-balance.png` | Deposit balance on the patient record | `test_balance_adds_up_across_multiple_deposits` |

Other related tests: `test_deposit_input_is_validated`, `test_application_spans_deposits_oldest_first`, `test_cannot_apply_more_than_the_deposit_balance_or_the_invoice_balance`, `test_the_same_balance_cannot_be_spent_twice`, `test_another_patients_deposit_is_never_used`, `test_refunds_need_the_refund_permission`, `test_the_ledger_always_reconciles_with_the_deposit_rows`, `test_deposit_settlements_are_not_counted_as_drawer_cash`.

Concurrency: six processes applying the same 1,000.00 balance to six invoices on MariaDB; exactly one succeeds (`test-results/12-mariadb-concurrency-check.txt`).

---

## 6. Advanced hospital management

Source: `app/Services/ManagementMetrics.php`, `app/Services/AlertCentre.php`, `app/Http/Controllers/ManagementController.php`, `app/Http/Controllers/AnalyticsController.php`, `app/Support/{DateRange,CsvExport}.php`, `resources/views/app/management/*`, `resources/views/app/analytics/*`, `resources/views/layouts/sidebarmenu.blade.php`, `config/hospital_permissions.php`

| Screenshot (`screenshots/06-advanced-hospital-management/`) | What it shows | Related tests (`ManagementDashboardTest`) |
|---|---|---|
| `01-management-dashboard-overview.png` | Full dashboard: patients, appointments, no-shows, beds, pharmacy alerts, revenue, outstanding, deposits, satisfaction | `test_dashboard_figures_match_the_underlying_records` |
| `02-operational-charts.png` | Appointments and revenue per day | same |
| `03-status-satisfaction-payment-mode-charts.png` | Status, satisfaction trend and payment-mode charts | same |
| `04-branch-and-date-filters.png` | Custom date range and branch filter applied | `test_branch_filters_narrow_branch_aware_figures`, `test_date_filters_change_the_figures` |
| `05-operational-overview.png` | Department activity, doctor workload and availability, ward occupancy, payment and deposit activity, with links to records | `test_doctor_utilisation_uses_the_weekly_schedule` |
| `06-centralised-alert-centre.png` | Alert centre: pharmacy, failed reminders, appointments, deposits, feedback | `test_alert_centre_collects_operational_alerts` |
| `07-reporting-and-analytics-index.png` | Report catalogue | `test_dashboard_operations_and_reports_render` |
| `08` to `13` (`*-report.png`) | Appointment performance, doctor utilisation, department activity, ward and bed occupancy, revenue and payments, patient satisfaction (each exports to CSV) | same |
| `14-dashboard-alert-banner-and-navigation.png` | Alert summary on the existing dashboard and new navigation entries | `test_access_is_role_based_and_alerts_follow_permissions` |
| `15-permission-catalogue-new-permissions.png` | New permissions on the existing permission grid | `test_new_permissions_are_in_the_catalogue_and_granted_to_admin` |
| `16-role-based-access-doctor-denied-reports.png` | Doctor without `management_reports` is denied | `test_access_is_role_based_and_alerts_follow_permissions` |
| `17-doctor-sees-only-permitted-alerts.png` | Doctor's alert centre limited to permitted areas | same |
| `18-pharmacist-role-limited-navigation.png` | Pharmacist sees only pharmacy navigation and stock alerts | same |

Unit tests: `DateRangeTest` (date presets, custom range parsing and capping, CSV formula neutralising).

---

## 7. Code evidence (`screenshots/07-code-evidence/`)

27 images of migrations, models, services (booking locks, reminder selection and delivery, FEFO dispensing, alert de-duplication, deposit locking and refunds), controllers, routes with permission middleware, the permission catalogue, the scheduler, rate limiters, the reminder command, management metrics and representative tests. File and line ranges: `test-results/code-screenshot-sources.txt`.

## 8. Testing evidence (`screenshots/08-testing-evidence/` and `test-results/`)

| Screenshot | Result file | Result |
|---|---|---|
| `01-baseline-test-suite-before-changes.png` | `00-baseline-test-run-before-changes.txt` | Original code: 273 passed (931 assertions) |
| `02-final-full-test-suite-summary.png` | `01-final-full-test-suite.txt`, `03-final-junit-report.xml` | Final: 360 passed (1575 assertions), 0 failures |
| `03-...png`, `04-...png` | `02-new-enhancement-tests.txt` | New tests: 87 passed (644 assertions) |
| `05-php-syntax-check.png` | `04-php-syntax-check.txt` | 399 PHP files, 0 syntax errors |
| `06-new-routes-with-permission-middleware.png` | `05-route-list-new-routes.txt`, `06-route-middleware-deposits-example.txt` | New routes and their middleware |
| `07-permission-catalogue-sync-check.png` | `07-permission-sync-check.txt` | Catalogue in sync |
| `08-scheduled-tasks.png` | `08-scheduler-list.txt` | Reminders every 5 minutes, pharmacy scan hourly |
| `09-migration-status-mariadb.png` | `09-migrate-status-mariadb.txt` | All migrations applied on MariaDB |
| `10-reminder-command-idempotent-and-honest.png` | `10-reminder-command-output.txt` | Re-runs create no duplicates; provider problems reported |
| `11-pharmacy-alert-scan-no-duplicates.png` | `11-pharmacy-alert-command-output.txt` | Re-scan raises no duplicate alerts |
| `12-mariadb-concurrency-race-results.png` | `12-mariadb-concurrency-check.txt`, `concurrency-scripts/` | 1 of 6 bookings, 1 of 6 deposit applications, 2 of 6 dispenses succeed; nothing negative |
| `13-migration-rollback-and-reapply.png` | `13-migration-rollback-check.txt` | New migrations roll back and re-apply cleanly |
| `14-route-smoke-test.png` | `14-route-smoke-test.txt` | 102 pages 2xx, 0 server errors (4xx are POST-only routes, plus the token-protected cron URL that returns 404 by design) |

## Limitations and unavailable integrations

- **SMS and email delivery:** no ICTCore server, SMS gateway or SMTP server was available. Messages show as "failed (provider not configured)" or "logged only". Nothing was claimed as sent. Successful delivery is covered by automated tests only.
- **Docker:** not installed, so `smoke-test.sh` ran unmodified with a small shim that forwards its `docker compose exec app ...` calls to the local PHP. The application ran under `php artisan serve` against a local portable MariaDB.
- **Row locking in the automated suite:** the project's PHPUnit suite uses in-memory SQLite, where row locks do nothing. Real concurrency was therefore checked separately on MariaDB (`test-results/12-mariadb-concurrency-check.txt`).
- **Frontend build:** the views use static assets from `public/` and none use `@vite`, so no asset build was needed. Charts use the `public/js/Chart.min.js` file that was already in the project.
- **Online payments:** deposits are recorded as received at the desk. No card gateway is charged; the existing payment gateway screen still only stores settings.
- **Branch filter scope:** branch filtering applies to appointments, invoices, payments, deposits and feedback. Patients, beds and pharmacy stock have no branch in the existing schema, so they stay hospital-wide.
- **Version control:** the workspace was delivered as a zip, not a Git repository, so there is no Git history for these changes. Nothing was committed or pushed.
