<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

DG\BypassFinals::allowPaths(['*/app/Services/*', '*/app/Actions/*', '*/app/Models/Database.php']);
DG\BypassFinals::enable(bypassReadOnly: false);
