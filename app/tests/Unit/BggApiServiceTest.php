<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\BggApiException;
use App\Service\BggApiService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class BggApiServiceTest extends TestCase
{
    private const THING = <<<'XML'
        <items>
          <item type="boardgame" id="13">
            <name type="primary" value="Catan"/>
            <name type="alternate" value="Les Colons de Catane"/>
            <description>Un jeu &amp;amp; ses colons.</description>
            <minplayers value="3"/><maxplayers value="4"/><playingtime value="90"/><minage value="10"/>
            <yearpublished value="1995"/>
            <link type="boardgamemechanic" id="1" value="Dice Rolling"/>
            <link type="boardgamecategory" id="2" value="Negotiation"/>
            <link type="boardgameexpansion" id="926" value="Catan: Seafarers"/>
            <statistics><ratings>
              <usersrated value="120000"/><average value="7.1"/><averageweight value="2.3"/>
              <ranks><rank name="boardgame" value="500"/></ranks>
            </ratings></statistics>
            <versions>
              <item><yearpublished value="2010"/><canonicalname value="Catane (2010)"/>
                <image>//cf.geekdo-images.com/boite-2010.jpg</image>
                <link type="language" id="2184" value="French"/><link type="boardgamepublisher" id="1" value="Ancien Éditeur"/></item>
              <item><yearpublished value="2015"/><canonicalname value="Catane  (2015) l\'édition"/>
                <link type="language" id="2184" value="French"/>
                <link type="boardgamepublisher" id="2" value="Filosofia"/><link type="boardgamepublisher" id="3" value="L\'Atelier   Jeux"/></item>
              <item><yearpublished value="2020"/><canonicalname value="Catan Multi"/>
                <image>https://cf.geekdo-images.com/multi.jpg</image>
                <link type="language" id="2184" value="French"/><link type="language" id="2000" value="English"/><link type="boardgamepublisher" id="4" value="Multi"/></item>
            </versions>
          </item>
        </items>
        XML;

    private function service(MockResponse ...$responses): BggApiService
    {
        return new BggApiService(new MockHttpClient($responses), '');
    }

    public function testLeTitreFrancaisVientDeLEditionMonolingueLaPlusRecente(): void
    {
        $games = $this->service(new MockResponse(self::THING))->fetchGamesDetails(['13']);

        self::assertCount(1, $games);
        // 2015 gagne sur 2010 ; l'édition multilingue de 2020 est écartée ; apostrophe échappée et espaces normalisés.
        self::assertSame("Catane (2015) l'édition", $games[0]['nameFr']);
        self::assertSame('Catan', $games[0]['name']);
    }

    public function testLEditionFrancaiseDonneEditeurEtAnneeDeLEditionRetenue(): void
    {
        $game = $this->service(new MockResponse(self::THING))->fetchGamesDetails(['13'])[0];

        // Trois titres distincts à égalité (une seule édition chacun) : la plus récente, 2015, l'emporte ;
        // l'édition multilingue de 2020 est écartée, tout comme son image.
        self::assertSame("Catane (2015) l'édition", $game['editionFr']['title']);
        self::assertSame(2015, $game['editionFr']['year']);
        self::assertSame("Filosofia, L'Atelier Jeux", $game['editionFr']['publisher']);
        // Aucune édition de ce titre n'a d'image : on n'emprunte pas la boîte d'un autre titre.
        self::assertNull($game['editionFr']['imageUrl']);
    }

    public function testLEditionRetenueEstCelleDuTitreLePlusRepanduEtNonLaPlusRecente(): void
    {
        $xml = <<<'XML'
            <items><item type="boardgame" id="1"><name type="primary" value="Azul"/>
              <versions>
                <item><yearpublished value="2017"/><canonicalname value="Azul"/><image>//cf.geekdo-images.com/azul-2017.jpg</image>
                  <link type="language" id="1" value="French"/><link type="boardgamepublisher" id="1" value="Plan B Games"/></item>
                <item><yearpublished value="2023"/><canonicalname value="Azul Mini"/>
                  <link type="language" id="1" value="French"/><link type="boardgamepublisher" id="2" value="Mini Éditeur"/></item>
                <item><yearpublished value="2018"/><canonicalname value="azul"/><image>//cf.geekdo-images.com/azul-2018.jpg</image>
                  <link type="language" id="1" value="French"/><link type="boardgamepublisher" id="3" value="Next Move Games"/></item>
              </versions>
            </item></items>
            XML;

        $game = $this->service(new MockResponse($xml))->fetchGamesDetails(['1'])[0];

        // « Azul » (deux éditions, casse ignorée) bat « Azul Mini » (une, plus récente) ; 2018 est la plus récente des deux.
        self::assertSame('azul', $game['nameFr']);
        self::assertSame(2018, $game['editionFr']['year']);
        self::assertSame('Next Move Games', $game['editionFr']['publisher']);
        self::assertSame('https://cf.geekdo-images.com/azul-2018.jpg', $game['editionFr']['imageUrl']);
    }

    public function testLEditeurDOrigineEstLePremierEditeurCiteSurLaFicheDuJeu(): void
    {
        $xml = '<items><item type="boardgame" id="1"><name type="primary" value="Catan"/><yearpublished value="1995"/>'
            .'<link type="boardgamepublisher" id="1" value="KOSMOS"/><link type="boardgamepublisher" id="2" value="999 Games"/>'
            .'<versions><item><yearpublished value="1995"/><canonicalname value="Catan"/>'
            .'<link type="boardgamepublisher" id="3" value="Competo / Marektoy"/></item></versions></item></items>';

        // L'édition de 1995 citée en premier est une édition scandinave : la fiche du jeu fait foi.
        self::assertSame('KOSMOS', $this->service(new MockResponse($xml))->fetchGamesDetails(['1'])[0]['publisherOriginal']);
    }

    public function testSansEditeurSurLaFicheLEditeurDOrigineVientDesEditions(): void
    {
        $game = $this->service(new MockResponse(self::THING))->fetchGamesDetails(['13'])[0];

        // Le jeu date de 1995 mais aucune édition n'est de 1995 : la plus ancienne (2010) donne l'éditeur.
        self::assertSame('Ancien Éditeur', $game['publisherOriginal']);
    }

    public function testSansEditeurSurLaFicheOnPrendLEditionDeLAnneeDuJeuToutesLanguesConfondues(): void
    {
        $xml = <<<'XML'
            <items><item type="boardgame" id="1"><name type="primary" value="Azul"/><yearpublished value="2017"/>
              <versions>
                <item><yearpublished value="2018"/><canonicalname value="Azul"/>
                  <link type="language" id="1" value="French"/><link type="boardgamepublisher" id="3" value="Next Move Games"/></item>
                <item><yearpublished value="2017"/><canonicalname value="Azul"/>
                  <link type="language" id="2" value="English"/><link type="boardgamepublisher" id="1" value="Plan B Games"/><link type="boardgamepublisher" id="2" value="Next Move Games"/></item>
                <item><yearpublished value="2017"/><canonicalname value="Azul (2)"/>
                  <link type="boardgamepublisher" id="4" value="Autre"/></item>
              </versions>
            </item></items>
            XML;

        $game = $this->service(new MockResponse($xml))->fetchGamesDetails(['1'])[0];

        self::assertSame('Plan B Games, Next Move Games', $game['publisherOriginal']);
    }

    public function testSansAucunEditeurLEditeurDOrigineEstNul(): void
    {
        $xml = '<items><item type="boardgame" id="1"><name type="primary" value="Azul"/></item></items>';

        self::assertNull($this->service(new MockResponse($xml))->fetchGamesDetails(['1'])[0]['publisherOriginal']);
    }

    public function testSansEditionFrancaiseLeTitreFrancaisEstNul(): void
    {
        $xml = '<items><item type="boardgame" id="1"><name type="primary" value="Azul"/>'
            .'<name type="alternate" value="Azul (édition française)"/></item></items>';

        $games = $this->service(new MockResponse($xml))->fetchGamesDetails(['1']);

        self::assertNull($games[0]['nameFr']);
        self::assertNull($games[0]['editionFr']);
    }

    public function testLesNomsAlternatifsLatinsSontGardesSansDoublonNiAlphabetsEtrangersNiPlafondDepasse(): void
    {
        $alts = '<name type="alternate" value="Jinxo"/><name type="alternate" value="DITO"/><name type="alternate" value="Dito"/>'
            .'<name type="alternate" value="ディト"/><name type="alternate" value="Дито"/><name type="alternate" value="Catan"/>';
        for ($i = 1; $i <= 12; ++$i) {
            $alts .= '<name type="alternate" value="Alias '.$i.'"/>';
        }
        $xml = '<items><item type="boardgame" id="1"><name type="primary" value="Catan"/>'.$alts.'</item></items>';

        $names = $this->service(new MockResponse($xml))->fetchGamesDetails(['1'])[0]['altNames'];

        self::assertCount(8, $names);
        self::assertSame(['Jinxo', 'DITO'], \array_slice($names, 0, 2));
        self::assertNotContains('Catan', $names);
        self::assertNotContains('ディト', $names);
        self::assertNotContains('Дито', $names);
    }

    public function testLesDonneesDeFicheSontLues(): void
    {
        $game = $this->service(new MockResponse(self::THING))->fetchGamesDetails(['13'])[0];

        self::assertSame(3, $game['minPlayers']);
        self::assertSame(4, $game['maxPlayers']);
        self::assertSame(2.3, $game['complexity']);
        self::assertSame(500, $game['bggRank']);
        self::assertSame(['Dice Rolling'], $game['mechanics']);
        self::assertSame(['926'], $game['expansionIds']);
    }

    public function testPlusDeVingtIdentifiantsSontRefuses(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service()->fetchGamesDetails(array_map('strval', range(1, 21)));
    }

    public function testUnStatutDefinitifLeveUneExceptionPortantLeCode(): void
    {
        try {
            $this->service(new MockResponse('', ['http_code' => 400]))->fetchGamesDetails(['1']);
            self::fail('Une BggApiException était attendue.');
        } catch (BggApiException $e) {
            self::assertSame(400, $e->getCode());
        }
    }

    public function testUneCollectionPriveeDonneUnMessageClair(): void
    {
        try {
            $this->service(new MockResponse('', ['http_code' => 401]))->fetchCollection('inconnu');
            self::fail('Une BggApiException était attendue.');
        } catch (BggApiException $e) {
            self::assertSame(401, $e->getCode());
            self::assertStringContainsString('publique', $e->getMessage());
        }
    }

    public function testLaCollectionIndiqueLesExtensionsEtLesNotes(): void
    {
        $xml = '<items>'
            .'<item objectid="13" subtype="boardgame"><stats><rating value="8"/></stats></item>'
            .'<item objectid="926" subtype="boardgameexpansion"><stats><rating value="N/A"/></stats></item>'
            .'</items>';

        $items = $this->service(new MockResponse($xml))->fetchCollection('joueur', true);

        self::assertSame(
            [
                ['bggId' => '13', 'userRating' => 8.0, 'isExpansion' => false],
                ['bggId' => '926', 'userRating' => null, 'isExpansion' => true],
            ],
            $items,
        );
    }

    private function sondage(string $resultats): array
    {
        $xml = '<items><item type="boardgame" id="7"><name type="primary" value="Sondé"/>'
            .'<minplayers value="1"/><maxplayers value="5"/><playingtime value="30"/><minage value="8"/>'
            .'<poll name="suggested_numplayers" title="User Suggested Number of Players" totalvotes="0">'.$resultats.'</poll>'
            .'</item></items>';

        return $this->service(new MockResponse($xml))->fetchGamesDetails(['7'])[0];
    }

    private function vote(string $joueurs, int $best, int $recommended, int $not): string
    {
        return '<results numplayers="'.$joueurs.'">'
            .'<result value="Best" numvotes="'.$best.'"/><result value="Recommended" numvotes="'.$recommended.'"/>'
            .'<result value="Not Recommended" numvotes="'.$not.'"/></results>';
    }

    public function testLeSondageDonneLesNombresIdealsEtConseilles(): void
    {
        $game = $this->sondage(
            $this->vote('1', 0, 2, 20)
            .$this->vote('2', 30, 20, 1)
            .$this->vote('3', 5, 30, 2)
            .$this->vote('4', 2, 3, 40)
            .$this->vote('5+', 0, 0, 30),
        );

        // Idéal : le nombre qui récolte le plus de « Best ». Conseillé : Best + Recommended l'emportent sur Not Recommended.
        self::assertSame([2], $game['bestPlayers']);
        self::assertSame([2, 3], $game['recommendedPlayers']);
    }

    public function testUnSondageTropPeuVoteResteInconnu(): void
    {
        $game = $this->sondage($this->vote('2', 1, 1, 0));

        self::assertNull($game['bestPlayers']);
        self::assertNull($game['recommendedPlayers']);
    }

    public function testSansSondageLesNombresDeJoueursSontInconnus(): void
    {
        $game = $this->service(new MockResponse(self::THING))->fetchGamesDetails(['13'])[0];

        self::assertNull($game['bestPlayers']);
    }
}
