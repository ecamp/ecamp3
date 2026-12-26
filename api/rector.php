<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\CodeQuality\Rector\ClassMethod\LocallyCalledStaticMethodToNonStaticRector;
use Rector\CodeQuality\Rector\Equal\UseIdenticalOverEqualWithSameTypeRector;
use Rector\CodeQuality\Rector\If_\SimplifyIfReturnBoolRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\If_\RemoveDeadInstanceOfRector;
use Rector\Php74\Rector\Closure\ClosureToArrowFunctionRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\AddIntersectionVarToMockObjectPropertyRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\AddSeeTestAnnotationRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\AddInstanceofAssertForNullableArgumentRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\AddInstanceofAssertForNullableInstanceRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\NoSetupWithParentCallOverrideRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertEmptyNullableObjectToAssertInstanceofRector;
use Rector\PHPUnit\CodeQuality\Rector\StmtsAwareInterface\DeclareStrictTypesTestsRector;
use Rector\PHPUnit\PHPUnit120\Rector\Class_\AllowMockObjectsWhereParentClassRector;
use Rector\Privatization\Rector\Class_\FinalizeTestCaseClassRector;
use Rector\Renaming\Rector\FuncCall\RenameFunctionRector;
use Rector\Symfony\Symfony73\Rector\Class_\ConstraintOptionsToNamedArgumentsRector;
use Rector\TypeDeclaration\Rector\Class_\TypedPropertyFromCreateMockAssignRector;

// @noinspection PhpUnhandledExceptionInspection
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/public',
        __DIR__.'/config',
        __DIR__.'/migrations',
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withComposerBased(doctrine: true, phpunit: true, symfony: true)
    ->withPreparedSets(deadCode: true, codeQuality: true, privatization: true, rectorPreset: true, phpunitCodeQuality: true, symfonyCodeQuality: true)
    ->withAttributesSets(all: true)
    ->withPhpSets(
        php86: true
    )
    ->withConfiguredRule(RenameFunctionRector::class, [
        'implode' => 'join',
        'join' => 'join',
    ])
    ->withSkip([
        AddIntersectionVarToMockObjectPropertyRector::class,
        AddInstanceofAssertForNullableArgumentRector::class,
        AddInstanceofAssertForNullableInstanceRector::class,
        AddSeeTestAnnotationRector::class,
        AllowMockObjectsWhereParentClassRector::class,
        AssertEmptyNullableObjectToAssertInstanceofRector::class,
        ClosureToArrowFunctionRector::class,
        ConstraintOptionsToNamedArgumentsRector::class,
        DeclareStrictTypesTestsRector::class,
        FinalizeTestCaseClassRector::class,
        LocallyCalledStaticMethodToNonStaticRector::class,
        NoSetupWithParentCallOverrideRector::class,
        PreferPHPUnitThisCallRector::class,
        RemoveDeadInstanceOfRector::class,
        SimplifyIfReturnBoolRector::class,
        ThrowWithPreviousExceptionRector::class,
        TypedPropertyFromCreateMockAssignRector::class,
        UseIdenticalOverEqualWithSameTypeRector::class,
        ClassPropertyAssignToConstructorPromotionRector::class => [
            __DIR__.'/src/DTO/*',
        ],
    ])
;
