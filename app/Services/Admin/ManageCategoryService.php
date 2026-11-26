<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\DTOs\Auth\AuditEntryData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\Category;
use App\Models\Event;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use Illuminate\Support\Facades\DB;

final readonly class ManageCategoryService
{
    public function __construct(
        private AuditLogRepositoryInterface $auditLogs,
    ) {}

    /** @param array{name: string, slug: string} $attributes */
    public function create(int $adminUserId, array $attributes, ?string $ipAddress): Category
    {
        return DB::transaction(function () use ($adminUserId, $attributes, $ipAddress): Category {
            $category = Category::query()->create($attributes);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $adminUserId,
                action: 'category_created',
                entityType: 'categories',
                entityId: (string) $category->id,
                metadata: $attributes,
                ipAddress: $ipAddress,
            ));

            return $category;
        });
    }

    /** @param array<string, mixed> $attributes */
    public function update(int $adminUserId, int $categoryId, array $attributes, ?string $ipAddress): Category
    {
        $category = Category::query()->find($categoryId);

        if ($category === null) {
            throw BusinessRuleViolationException::withCode('CATEGORY_NOT_FOUND', 'Category not found.');
        }

        return DB::transaction(function () use ($adminUserId, $category, $attributes, $ipAddress): Category {
            $category->update($attributes);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $adminUserId,
                action: 'category_updated',
                entityType: 'categories',
                entityId: (string) $category->id,
                metadata: $attributes,
                ipAddress: $ipAddress,
            ));

            return $category->refresh();
        });
    }

    public function delete(int $adminUserId, int $categoryId, ?string $ipAddress): void
    {
        $category = Category::query()->find($categoryId);

        if ($category === null) {
            throw BusinessRuleViolationException::withCode('CATEGORY_NOT_FOUND', 'Category not found.');
        }

        if (Event::query()->where('category_id', $categoryId)->exists()) {
            throw BusinessRuleViolationException::withCode(
                'CATEGORY_IN_USE',
                'Cannot delete a category that is linked to existing events.',
            );
        }

        DB::transaction(function () use ($adminUserId, $category, $ipAddress): void {
            $id = (string) $category->id;
            $category->delete();

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $adminUserId,
                action: 'category_deleted',
                entityType: 'categories',
                entityId: $id,
                metadata: [],
                ipAddress: $ipAddress,
            ));
        });
    }
}
