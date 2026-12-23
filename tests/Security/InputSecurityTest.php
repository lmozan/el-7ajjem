<?php

namespace App\Tests\Security;

use App\Entity\User;

/**
 * Entrées utilisateur : XSS (auto-échappement Twig), injection SQL (requêtes paramétrées),
 * mots de passe hachés, en-têtes de sécurité HTTP.
 */
final class InputSecurityTest extends SecurityWebTestCase
{
    public function testNomMalveillantAfficheSansEtreExecute(): void
    {
        $this->alice->setFirstName('<script>alert(1)</script>');
        $this->em->flush();

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin/clients');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testInjectionSqlDansLesFiltresSansEffet(): void
    {
        $this->client->request('GET', '/services', ['category' => "coupe' OR '1'='1", 'maxPrice' => '1 OR 1=1', 'maxDuration' => '30; DROP TABLE user']);
        self::assertResponseIsSuccessful();

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin/clients', ['q' => "' OR 1=1 -- "]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('main', 'alice@test.local');

        self::assertSame(3, $this->em->getRepository(User::class)->count([]), 'Aucune table ne doit être touchée');
    }

    public function testInscriptionHacheLeMotDePasse(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->selectButton("S'inscrire")->form([
            'registration_form[firstName]' => 'Chloé',
            'registration_form[lastName]' => 'Test',
            'registration_form[email]' => 'chloe@test.local',
            'registration_form[plainPassword][first]' => self::PASSWORD,
            'registration_form[plainPassword][second]' => self::PASSWORD,
        ]);
        $form['registration_form[agreeTerms]']->tick();
        // Jeton CSRF "sans état" : Symfony vérifie que la requête vient bien du même site
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'chloe@test.local']);
        self::assertNotNull($user, "L'inscription doit créer le compte");
        self::assertNotSame(self::PASSWORD, $user->getPassword(), 'Jamais en clair');
        self::assertTrue(password_verify(self::PASSWORD, (string) $user->getPassword()), 'Hash natif (bcrypt/argon2)');
        self::assertSame(['ROLE_USER'], $user->getRoles(), "L'inscription ne donne jamais ROLE_ADMIN");
    }

    public function testEnTetesDeSecurite(): void
    {
        $this->client->request('GET', '/');
        $headers = $this->client->getResponse()->headers;

        self::assertStringContainsString("default-src 'self'", (string) $headers->get('Content-Security-Policy'));
        self::assertStringContainsString("frame-ancestors 'none'", (string) $headers->get('Content-Security-Policy'));
        self::assertSame('DENY', $headers->get('X-Frame-Options'));
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
    }
}
