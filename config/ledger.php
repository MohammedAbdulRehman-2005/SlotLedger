<?php

declare(strict_types=1);

return ['hold' => max(1, (int) env('HOLD_SECONDS', 600)), 'key' => env('RAZORPAY_KEY'), 'secret' => env('RAZORPAY_SECRET'), 'hook' => env('RAZORPAY_WEBHOOK_SECRET')];
