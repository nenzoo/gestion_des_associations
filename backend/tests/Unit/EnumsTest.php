<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutDemande;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Enums\TypeOperation;
use PHPUnit\Framework\TestCase;
use ValueError;

class EnumsTest extends TestCase
{
    public function test_role_enum_exposes_exact_expected_values(): void
    {
        $this->assertSame(
            ['ADMINISTRATEUR', 'ETUDIANT', 'PRESIDENT', 'SECRETAIRE', 'TRESORIER'],
            array_map(static fn (Role $case): string => $case->value, Role::cases())
        );

        $this->expectException(ValueError::class);
        Role::from('INCONNU');
    }

    public function test_statut_adhesion_enum_exposes_exact_expected_values(): void
    {
        $this->assertSame(
            ['ACTIVE', 'REVOQUEE'],
            array_map(static fn (StatutAdhesion $case): string => $case->value, StatutAdhesion::cases())
        );

        $this->expectException(ValueError::class);
        StatutAdhesion::from('SUSPENDUE');
    }

    public function test_statut_demande_enum_exposes_exact_expected_values(): void
    {
        $this->assertSame(
            ['EN_ATTENTE', 'ACCEPTEE', 'REFUSEE'],
            array_map(static fn (StatutDemande $case): string => $case->value, StatutDemande::cases())
        );

        $this->expectException(ValueError::class);
        StatutDemande::from('ANNULEE');
    }

    public function test_type_operation_enum_exposes_exact_expected_values(): void
    {
        $this->assertSame(
            ['RECETTE', 'DEPENSE'],
            array_map(static fn (TypeOperation $case): string => $case->value, TypeOperation::cases())
        );

        $this->expectException(ValueError::class);
        TypeOperation::from('VIREMENT');
    }

    public function test_statut_evenement_enum_exposes_exact_expected_values(): void
    {
        $this->assertSame(
            ['BROUILLON', 'A_VENIR', 'TERMINE', 'ANNULE'],
            array_map(static fn (StatutEvenement $case): string => $case->value, StatutEvenement::cases())
        );

        $this->expectException(ValueError::class);
        StatutEvenement::from('ARCHIVE');
    }

    public function test_statut_inscription_enum_exposes_exact_expected_values(): void
    {
        $this->assertSame(
            ['ACTIVE', 'CONFIRME', 'EN_ATTENTE_PAIEMENT', 'EXPIREE', 'ANNULEE'],
            array_map(static fn (StatutInscription $case): string => $case->value, StatutInscription::cases())
        );

        $this->expectException(ValueError::class);
        StatutInscription::from('REFUSEE');
    }
}
