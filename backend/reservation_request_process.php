<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

extract((new Trimex\ReservationsController())->manageRequests(), EXTR_SKIP);
