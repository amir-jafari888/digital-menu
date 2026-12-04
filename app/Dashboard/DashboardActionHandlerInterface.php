<?php
declare(strict_types=1);
namespace App\Dashboard;
interface DashboardActionHandlerInterface { /** @return array<string,mixed> */ public function execute(DashboardActionContext $context,array $input): array; }