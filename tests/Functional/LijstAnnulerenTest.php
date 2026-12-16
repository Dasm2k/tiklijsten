<?php

namespace App\Tests\Functional;

use App\Entity\Aanwezigheidslijst;
use App\Entity\Afdeling;
use App\Entity\Handeling;
use App\Entity\Persoon;
use App\Entity\Post;
use App\Entity\Tikking;
use App\Enum\Rol;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Een verkeerd aangemaakte lijst annuleren kan zolang niemand getikt heeft. */
final class LijstAnnulerenTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Afdeling $afdeling;
    private Post $post;
    private Persoon $jan;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        static::getContainer()->get('cache.rate_limiter')->clear();
        $tool = new SchemaTool($this->em);
        $meta = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($meta);
        $tool->createSchema($meta);

        $hasher = static::getContainer()->get('security.user_password_hasher');
        $this->post = (new Post())->setCode('BO')->setNaam('Boom');
        $this->afdeling = (new Afdeling())->setSlug('boom-rumst')->setNaam('Post Boom/Rumst')->setTitel('Brandweer Boom');
        $tikpc = (new Persoon())->setAfdeling($this->afdeling)->setTiknummer(2850)->setNaam('Boom')->setVoornaam('Centrale')
            ->setRol(Rol::POST)->setSysteemaccount(true)->setPost($this->post)->setVastPeloton(1)->setSessieduur(0);
        $tikpc->setCode($hasher->hashPassword($tikpc, '1111'));
        $beheerder = (new Persoon())->setAfdeling($this->afdeling)->setTiknummer(200)->setNaam('Lijsten')->setVoornaam('Lies')
            ->setRol(Rol::LIJSTEN)->setPost($this->post);
        $beheerder->setCode($hasher->hashPassword($beheerder, '2222'));
        $this->jan = (new Persoon())->setAfdeling($this->afdeling)->setTiknummer(101)->setNaam('Peeters')->setVoornaam('Jan')
            ->setPost($this->post)->setPeloton(1);
        $this->jan->setCode($hasher->hashPassword($this->jan, '4321'));
        foreach ([$this->post, $this->afdeling, $tikpc, $beheerder, $this->jan] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();
    }

    private function login(string $nummer, string $code): void
    {
        $crawler = $this->client->request('GET', '/login/boom-rumst');
        $this->client->submit($crawler->selectButton('Aanmelden')->form(['tiknummer' => $nummer, 'code' => $code]));
        self::assertResponseRedirects('/dashboard');
    }

    private function lijst(int $nummer, int $volgnummer, bool $metTikking = false): Aanwezigheidslijst
    {
        $lijst = (new Aanwezigheidslijst())->setAfdeling($this->afdeling)->setPost($this->post)
            ->setNummer($nummer)->setVolgnummer($volgnummer)->setPeloton(1)->setInfo('Test')
            ->setStart(new \DateTimeImmutable('-1 hour'));
        $this->em->persist($lijst);
        if ($metTikking) {
            $tikking = (new Tikking())->setVolgnummer(1)->setPersoon($this->jan)->setEinde(new \DateTimeImmutable());
            $lijst->addTikking($tikking);
            $this->em->persist($tikking);
        }
        $this->em->flush();
        return $lijst;
    }

    private function isGeannuleerd(int $id): bool
    {
        $this->em->clear();
        $this->em->getFilters()->disable('soft_delete');
        try {
            return $this->em->find(Aanwezigheidslijst::class, $id)->isVerwijderd();
        } finally {
            $this->em->getFilters()->enable('soft_delete');
        }
    }

    public function testTikPcAnnuleertLegeLijst(): void
    {
        $lijst = $this->lijst(1, 1);
        $id = $lijst->getId();
        $this->login('2850', '1111');

        $crawler = $this->client->request('GET', '/tikken/lijst/'.$id);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-annuleren-uitleg]'), 'geen uitleg zolang annuleren kan');
        self::assertCount(0, $crawler->filter('form[action$="/annuleren"][data-bevestig]'), 'bevestiging via modal, niet via confirm()');
        self::assertCount(1, $crawler->filter('.modal form[action$="/annuleren"]'));
        $this->client->submit($crawler->filter('form[action$="/annuleren"]')->form());
        self::assertResponseRedirects('/tikken');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Lijst #1 is geannuleerd');

        self::assertTrue($this->isGeannuleerd($id));
        $this->client->request('GET', '/tikken/lijst/'.$id);
        self::assertResponseStatusCodeSame(404);

        // De annulering staat in de historiek.
        self::assertNotNull($this->em->getRepository(Handeling::class)->findOneBy(['actie' => 'verwijderen', 'objectId' => $id, 'objectType' => Aanwezigheidslijst::class]));

        // De volgende lijst van het peloton krijgt het vrijgekomen nummer.
        $repo = $this->em->getRepository(Aanwezigheidslijst::class);
        $afdeling = $this->em->find(Afdeling::class, $this->afdeling->getId());
        self::assertSame(1, $repo->volgendVolgnummer($afdeling, 1));
        self::assertSame(2, $repo->volgendNummer($afdeling), 'het interne nummer wordt nooit hergebruikt');
    }

    public function testLijstMetTikkingKanNietGeannuleerdWorden(): void
    {
        $lijst = $this->lijst(1, 1, true);
        $id = $lijst->getId();
        $this->login('2850', '1111');

        $crawler = $this->client->request('GET', '/tikken/lijst/'.$id);
        self::assertCount(0, $crawler->filter('form[action$="/annuleren"]'), 'geen actieve knop als er al getikt is');
        self::assertSelectorTextContains('[data-annuleren-uitleg]', 'Annuleren kan enkel als er nog niemand getikt heeft.');

        // Ook een rechtstreekse aanvraag wordt geweigerd.
        $this->client->request('POST', '/tikken/lijst/'.$id.'/annuleren', ['_token' => 'ongeldig']);
        self::assertResponseRedirects('/tikken/lijst/'.$id);
        self::assertFalse($this->isGeannuleerd($id));
    }

    public function testServiceWeigertLijstMetTikking(): void
    {
        $lijst = $this->lijst(1, 1, true);
        $this->expectException(\App\Service\TikFout::class);
        $this->expectExceptionMessage('er heeft al iemand getikt');
        static::getContainer()->get(\App\Service\LijstService::class)->annuleer($lijst, $this->jan);
    }

    public function testLijstMetVerwijderdeTikkingKanWelGeannuleerdWorden(): void
    {
        $lijst = $this->lijst(1, 1, true);
        $lijst->getTikkingen()->first()->markeerVerwijderd();
        $this->em->flush();
        static::getContainer()->get(\App\Service\LijstService::class)->annuleer($lijst, $this->jan);
        self::assertTrue($this->isGeannuleerd($lijst->getId()));
    }

    public function testLijstbeheerderAnnuleertLegeLijst(): void
    {
        $leeg = $this->lijst(1, 1);
        $vol = $this->lijst(2, 2, true);
        $this->login('200', '2222');

        $crawler = $this->client->request('GET', '/lijsten/'.$vol->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form[action$="/annuleren"]'));
        self::assertSelectorExists('[data-annuleren-uitleg]');

        $crawler = $this->client->request('GET', '/lijsten/'.$leeg->getId());
        self::assertSelectorNotExists('[data-annuleren-uitleg]');
        $this->client->submit($crawler->filter('form[action$="/annuleren"]')->form());
        self::assertResponseRedirects('/lijsten');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'is geannuleerd');
        self::assertTrue($this->isGeannuleerd($leeg->getId()));
        self::assertFalse($this->isGeannuleerd($vol->getId()));
    }
}
