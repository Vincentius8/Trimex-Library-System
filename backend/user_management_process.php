<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

extract((new Trimex\MemberManagementController())->users(), EXTR_SKIP);
