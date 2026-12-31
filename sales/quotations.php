<?php

declare(strict_types=1);

// Sales & Receivables: quotations (shared page in sales/sales_ui.php).

require_once __DIR__ . '/sales_ui.php';

sales_doc_page($pdo, 'Quotation');
