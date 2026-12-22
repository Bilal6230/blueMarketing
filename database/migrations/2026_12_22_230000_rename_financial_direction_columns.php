<?php

// The same guarded migration is also available explicitly for existing
// disposable local databases. Normal fresh installs run it automatically.
return require database_path('pending-migrations/2026_12_22_230000_rename_financial_direction_columns.php');
