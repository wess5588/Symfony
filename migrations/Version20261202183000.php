<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Merge duplicate service records and prevent duplicate titles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE rendez_vous r INNER JOIN service duplicate_service ON duplicate_service.id = r.service_id INNER JOIN service canonical_service ON canonical_service.titre = duplicate_service.titre AND canonical_service.id < duplicate_service.id SET r.service_id = canonical_service.id');
        $this->addSql('DELETE duplicate_service FROM service duplicate_service INNER JOIN service canonical_service ON canonical_service.titre = duplicate_service.titre AND canonical_service.id < duplicate_service.id');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_SERVICE_TITRE ON service (titre)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_SERVICE_TITRE ON service');
    }
}
