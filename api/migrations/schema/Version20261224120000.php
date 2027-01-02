<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224120000 extends AbstractMigration {
    #[\Override]
    public function getDescription(): string {
        return 'Sort material item articles independently of the database collation';
    }

    public function up(Schema $schema): void {
        $this->addSql('ALTER TABLE material_item ALTER article TYPE TEXT COLLATE "und-x-icu"');
    }

    #[\Override]
    public function down(Schema $schema): void {
        $this->addSql('ALTER TABLE material_item ALTER article TYPE TEXT COLLATE "default"');
    }
}
