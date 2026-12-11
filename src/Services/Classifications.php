<?php

declare(strict_types=1);

namespace Firebed\AadeMyData\Services;

use Firebed\AadeMyData\Enums\ExpenseClassificationCategory;
use Firebed\AadeMyData\Enums\ExpenseClassificationType;
use Firebed\AadeMyData\Enums\IncomeClassificationCategory;
use Firebed\AadeMyData\Enums\IncomeClassificationType;
use Firebed\AadeMyData\Enums\InvoiceType;

class Classifications
{
    /** @var array<string, array<string, list<string>>> Invoice type => category => types */
    private static array $incomeClassifications;

    /** @var array<string, array<string, list<string>>> Invoice type => category => types */
    private static array $expenseClassifications;

    private static function loadIncomeClassifications(): void
    {
        if (! isset(self::$incomeClassifications)) {
            self::$incomeClassifications = require __DIR__.'/../../config/income-classifications.php';
        }
    }

    private static function loadExpenseClassifications(): void
    {
        if (! isset(self::$expenseClassifications)) {
            self::$expenseClassifications = require __DIR__.'/../../config/expense-classifications.php';
        }
    }

    /**
     * The income classifications allowed for an invoice type. Invoice types 1.6, 2.4 and 5.1 take the
     * classifications of the document they correlate to: pass its type as $correlatedType.
     */
    public static function incomeClassifications(InvoiceType|string $invoiceType, IncomeClassificationCategory|string|null $classificationCategory = null, InvoiceType|string|null $correlatedType = null): CategoryClassificationCollection|TypeClassificationCollection
    {
        $categories = self::incomeCategories($invoiceType, $correlatedType);

        return $classificationCategory === null ? $categories : $categories->get($classificationCategory);
    }

    private static function incomeCategories(InvoiceType|string $invoiceType, InvoiceType|string|null $correlatedType): CategoryClassificationCollection
    {
        self::loadIncomeClassifications();

        $key = self::classificationKey($invoiceType, $correlatedType);

        return new CategoryClassificationCollection(self::$incomeClassifications[$key] ?? [], true);
    }

    /**
     * The expense classifications allowed for an invoice type. Invoice types 1.6, 2.4 and 5.1 take the
     * classifications of the document they correlate to: pass its type as $correlatedType.
     */
    public static function expenseClassifications(InvoiceType|string $invoiceType, ExpenseClassificationCategory|string|null $classificationCategory = null, InvoiceType|string|null $correlatedType = null): CategoryClassificationCollection|TypeClassificationCollection
    {
        $categories = self::expenseCategories($invoiceType, $correlatedType);

        return $classificationCategory === null ? $categories : $categories->get($classificationCategory);
    }

    private static function expenseCategories(InvoiceType|string $invoiceType, InvoiceType|string|null $correlatedType): CategoryClassificationCollection
    {
        self::loadExpenseClassifications();

        $key = self::classificationKey($invoiceType, $correlatedType);

        return new CategoryClassificationCollection(self::$expenseClassifications[$key] ?? [], false);
    }

    public static function incomeClassificationExists(InvoiceType|string $invoiceType, IncomeClassificationCategory|string $category, IncomeClassificationType|string|null $type = null, InvoiceType|string|null $correlatedType = null): bool
    {
        $categories = self::incomeCategories($invoiceType, $correlatedType);

        return $categories->contains($category) && $categories->get($category)->contains($type);
    }

    public static function expenseClassificationExists(InvoiceType|string $invoiceType, ExpenseClassificationCategory|string $category, ExpenseClassificationType|string|null $type = null, InvoiceType|string|null $correlatedType = null): bool
    {
        $categories = self::expenseCategories($invoiceType, $correlatedType);

        return $categories->contains($category) && $categories->get($category)->contains($type);
    }

    /**
     * The config key to look up: the correlated document's type for invoice types that take its
     * classifications (1.6, 2.4, 5.1), the invoice type itself otherwise.
     */
    private static function classificationKey(InvoiceType|string $invoiceType, InvoiceType|string|null $correlatedType): string
    {
        $invoiceType = $invoiceType instanceof InvoiceType ? $invoiceType : (InvoiceType::tryFrom($invoiceType) ?? $invoiceType);

        if ($correlatedType !== null && $invoiceType instanceof InvoiceType && $invoiceType->usesCorrelatedClassifications()) {
            return $correlatedType instanceof InvoiceType ? $correlatedType->value : $correlatedType;
        }

        return $invoiceType instanceof InvoiceType ? $invoiceType->value : $invoiceType;
    }
}
