<?php
/** Retired volume-protocol test entry point. Never opens the live database. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Tests run from the command line only.\n");
}
fwrite(STDOUT, "The legacy volume API test suite is retired.\nRun the isolated timer suites from the project folder:\n  python tests/run_timer_db_test.py\n  python tests/run_timer_http_test.py\nThese use temporary services and never operate the ESP32.\n");
exit(0);
