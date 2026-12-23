<?php

namespace App\Tests\Security;

use App\Enum\ReservationStatus;

/**
 * CSRF : toute action qui modifie des données exige un jeton valide,
 * y compris les simples boutons (annuler, changer un statut, déconnexion).
 */
final class CsrfTest extends SecurityWebTestCase
{
    public function testAnnulationSansJetonRefusee(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('POST', '/compte/reservations/'.$this->bobReservation->getId().'/cancel', ['_token' => 'faux-jeton']);

        self::assertResponseRedirects('/compte/reservations');
        self::assertSame(ReservationStatus::Pending, $this->reload($this->bobReservation)->getStatus());
    }

    public function testAnnulationAvecLeJetonDeLaPageAcceptee(): void
    {
        $this->client->loginUser($this->bob);
        $crawler = $this->client->request('GET', '/compte/reservations/'.$this->bobReservation->getId());
        $this->client->submit($crawler->selectButton('Annuler')->form());

        self::assertResponseRedirects('/compte/reservations');
        self::assertSame(ReservationStatus::Cancelled, $this->reload($this->bobReservation)->getStatus());
    }

    public function testChangementDeStatutAdminSansJetonRefuse(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('POST', '/admin/reservations/'.$this->bobReservation->getId().'/status', [
            'status' => ReservationStatus::Confirmed->value,
            '_token' => 'faux-jeton',
        ]);

        self::assertResponseRedirects();
        self::assertSame(ReservationStatus::Pending, $this->reload($this->bobReservation)->getStatus());
    }

    public function testSuppressionDeClientSansJetonRefusee(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('POST', '/admin/clients/'.$this->alice->getId().'/delete', ['_token' => 'faux-jeton']);

        self::assertResponseRedirects();
        self::assertNotNull($this->reload($this->alice));
    }

    public function testDeconnexionParSimpleLienRefusee(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/logout');
        self::assertResponseStatusCodeSame(405);
    }
}
