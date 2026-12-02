<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202183319 extends AbstractMigration {
    #[\Override]
    public function getDescription(): string {
        return 'Add index on refresh token family';
    }

    public function up(Schema $schema): void {
        $this->addSql('CREATE INDEX IDX_9BACE7E1A5E6215B ON refresh_tokens (family)');
    }

    #[\Override]
    public function down(Schema $schema): void {
        $this->addSql('DROP INDEX IDX_9BACE7E1A5E6215B');
    }
}
