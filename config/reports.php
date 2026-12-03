<?php

/*
 * The sustainability report (part 8.5). A detailed report holds every trip's documents — a month is thousands of
 * pages — so it is built in the background (the queue, run by the scheduler's cron on shared hosting) and merged into
 * one file (StreamingPdfMerger).
 */
return [
    // Render a trip's report copy of its documents as soon as it completes (TripDocumentCache), so a report later
    // only merges ready files. Off in the tests (each completion would render a PDF).
    'warm_documents' => (bool) env('REPORTS_WARM_DOCUMENTS', true),

    // Trips whose documents one background job renders before it hands over to the next (a job must end well inside
    // a minute: the cron starts a worker every minute that stops after `worker_seconds`).
    'documents_per_job' => (int) env('REPORTS_DOCUMENTS_PER_JOB', 25),

    // How long a worker started by the scheduler keeps taking jobs before it stops (seconds; the cron runs it every minute).
    'worker_seconds' => (int) env('REPORTS_WORKER_SECONDS', 50),

    // Days a finished report file is kept for download before the daily clean-up removes it.
    'keep_days' => (int) env('REPORTS_KEEP_DAYS', 7),

    // Reports a user may have waiting or in progress at once.
    'max_pending_per_user' => (int) env('REPORTS_MAX_PENDING_PER_USER', 2),

    // The diversion target every letter compares against (FRD: "against the 85% target").
    'diversion_target' => 85,
];
