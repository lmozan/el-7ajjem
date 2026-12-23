<?php

namespace App\Tests\Security;

/**
 * Contrôle d'accès : access_control (security.yaml), rôles et ReservationVoter.
 */
final class AccessControlTest extends SecurityWebTestCase
{
    public function testVisiteurRedirigeVersLaConnexion(): void
    {
        foreach (['/compte', '/compte/reservations', '/admin', '/admin/clients'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/login', null, "$url doit exiger une connexion");
        }
    }

    public function testPagesPubliquesAccessibles(): void
    {
        foreach (['/', '/services', '/login', '/register'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful("$url doit être public");
        }
    }

    public function testClientNePeutPasOuvrirLAdmin(): void
    {
        $this->client->loginUser($this->alice);
        foreach (['/admin', '/admin/service', '/admin/reservations', '/admin/clients'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, "$url doit être refusé à un client");
        }
    }

    public function testAdminAccedeAuTableauDeBord(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
    }

    public function testClientVoitSaPropreReservation(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/compte/reservations/'.$this->bobReservation->getId());
        self::assertResponseIsSuccessful();
    }

    public function testClientNeVoitPasLaReservationDUnAutre(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/compte/reservations/'.$this->bobReservation->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testClientNePeutPasAnnulerLaReservationDUnAutre(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('POST', '/compte/reservations/'.$this->bobReservation->getId().'/cancel');
        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->reload($this->bobReservation)->getStatus()->isActive());
    }

    public function testIdentifiantNonNumeriqueDonne404(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/compte/reservations/1%20OR%201=1');
        self::assertResponseStatusCodeSame(404);
    }
}
