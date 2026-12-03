<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Nexia\Approval\Approval;
use Nexia\Approval\Contracts\ApprovalQueries;
use Nexia\Organization\Contracts\LegalEntity;

require dirname(__DIR__).'/vendor/autoload.php';

$entity = new class implements LegalEntity {
    public function key(): int { return 7; }
    public function publicId(): string { return 'entity-a'; }
    public function displayLabel(): string { return 'Legal Entity A'; }
    public function code(): string { return 'A'; }
    public function partyPublicId(): ?string { return null; }
    public function isActiveOrganization(): bool { return true; }
};
$queries = new class implements ApprovalQueries {
    public function first(LegalEntity $legalEntity, array $conditions, array $orders): ?array
    {
        return [$legalEntity, $conditions, $orders];
    }

    public function paginate(LegalEntity $legalEntity, array $conditions, array $orders, int $perPage, int $page): array
    {
        return ['data' => [$this->first($legalEntity, $conditions, $orders)], 'per_page' => $perPage, 'current_page' => $page];
    }
};
$container = new Container;
Container::setInstance($container);
$container->instance(ApprovalQueries::class, $queries);
$query = Approval::query($entity)->where('state', 'submitted')->orderByDesc('created_at');
$record = [$entity, [['boolean' => 'and', 'operator' => '=', 'field' => 'state', 'value' => 'submitted']], [
    ['field' => 'created_at', 'direction' => 'desc'],
]];
assert($query->first() === $record);
assert($query->paginate(5, 2) === ['data' => [$record], 'per_page' => 5, 'current_page' => 2]);

echo "Approval reads preserve the legal entity, filters, ordering and pagination.\n";
