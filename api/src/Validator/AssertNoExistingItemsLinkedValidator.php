<?php

declare(strict_types=1);

namespace App\Validator;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class AssertNoExistingItemsLinkedValidator extends ConstraintValidator {
    public function __construct(
        private readonly EntityManagerInterface $em
    ) {}

    public function validate(mixed $value, Constraint $constraint): void {
        if (!$constraint instanceof AssertNoExistingItemsLinked) {
            throw new UnexpectedTypeException($constraint, AssertNoExistingItemsLinked::class);
        }
        if (null === $value) {
            return;
        }
        if (!$value instanceof Collection) {
            throw new UnexpectedTypeException($value, Collection::class);
        }

        $unitOfWork = $this->em->getUnitOfWork();

        foreach ($value as $index => $item) {
            // An item loaded from persistent storage (referenced by IRI) is already
            // managed; a newly deserialized nested body is not yet persisted.
            if (is_object($item) && $unitOfWork->isInIdentityMap($item)) {
                $this->context->buildViolation($constraint->message)
                    ->atPath("[{$index}]")
                    ->setInvalidValue($item)
                    ->setCode(AssertNoExistingItemsLinked::EXISTING_ITEM_LINKED_ERROR)
                    ->addViolation()
                ;
            }
        }
    }
}
