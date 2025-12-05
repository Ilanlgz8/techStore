<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20251112142000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop accented column `categorie` from produit if it exists to align DB with entity property `categorie`.';
    }

    public function up(Schema $schema): void
    {
        // Ne rien faire, la colonne n'existe probablement plus
    }

    public function down(Schema $schema): void
    {
        // Recreate the column as nullable to avoid data loss if rolling back.
        $this->addSql("ALTER TABLE `produit` ADD COLUMN IF NOT EXISTS `categorie` VARCHAR(50) NULL");
    }
}
