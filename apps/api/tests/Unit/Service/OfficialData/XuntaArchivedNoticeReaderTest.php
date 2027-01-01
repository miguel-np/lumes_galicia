<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Command\ReadXuntaArchivedMultiNoticeCommand;
use App\Command\ReadXuntaArchivedNoticeCommand;
use App\Service\OfficialData\OfficialNoticeClock;
use App\Service\OfficialData\XuntaArchivedNoticeContract;
use App\Service\OfficialData\XuntaArchivedNoticeReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class XuntaArchivedNoticeReaderTest extends TestCase
{
    private const URL = 'https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/aviso-ficticio';

    public function testFetchesOnlyValidatedOfficialUrlAndProducesStructuredEvidence(): void
    {
        $raw = self::article();
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use ($raw): MockResponse {
            self::assertSame('GET', $method);
            self::assertSame(self::URL, $url);
            self::assertSame(0, $options['max_redirects']);
            self::assertTrue($options['verify_host']);
            self::assertTrue($options['verify_peer']);

            return self::response($raw);
        });
        $result = self::reader($http)->read(self::URL);
        self::assertSame(hash('sha256', $raw), $result['sha256']);
        self::assertSame('2027-01-01T19:00:00+00:00', $result['retrieved_at']);
        self::assertSame('Concello Ficticio', $result['municipality']);
        self::assertSame(1, $http->getRequestsCount());
    }

    #[DataProvider('invalidRequests')]
    public function testRejectsBeforeNetwork(string $url, string $environment): void
    {
        $http = new MockHttpClient(self::response(self::article()));

        try {
            self::reader($http, $environment)->read($url);
            self::fail('Untrusted request accepted.');
        } catch (\LogicException|\UnexpectedValueException) {
            self::assertSame(0, $http->getRequestsCount());
        }
    }

    /** @return iterable<array{string,string}> */
    public static function invalidRequests(): iterable
    {
        yield [self::URL, 'prod'];
        yield [str_replace('www.xunta.gal', 'example.com', self::URL), 'test'];
        yield [str_replace('https://', 'http://', self::URL), 'test'];
        yield [self::URL.'?x=1', 'test'];
        yield [self::URL.'#fragment', 'test'];
        yield [str_replace('www.xunta.gal', 'www.xunta.gal:443', self::URL), 'test'];
    }

    #[DataProvider('invalidResponses')]
    public function testRejectsUnusableProviderResponse(int $code, string $type): void
    {
        $http = new MockHttpClient(new MockResponse(self::article(), ['http_code' => $code, 'response_headers' => ['Content-Type: '.$type]]));
        $this->expectException(\UnexpectedValueException::class);
        self::reader($http)->read(self::URL);
    }

    /** @return iterable<array{int,string}> */
    public static function invalidResponses(): iterable
    {
        yield [503, 'text/html;charset=UTF-8'];
        yield [302, 'text/html;charset=UTF-8'];
        yield [200, 'application/json;charset=UTF-8'];
        yield [200, 'text/html;charset=ISO-8859-1'];
    }

    public function testCommandProvidesEvidenceAndReturnsNoDataOnFailure(): void
    {
        $command = new CommandTester(new ReadXuntaArchivedNoticeCommand(self::reader(new MockHttpClient(self::response(self::article())))));
        self::assertSame(0, $command->execute(['url' => self::URL]));
        $result = json_decode($command->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('historical_official_notice', $result['evidence_type']);
        self::assertSame('extinguished', $result['reported_status']);

        $unavailable = new CommandTester(new ReadXuntaArchivedNoticeCommand(self::reader(new MockHttpClient(new MockResponse('Unavailable', ['http_code' => 503])))));
        self::assertSame(1, $unavailable->execute(['url' => self::URL]));
        self::assertSame('{"status":"unavailable_or_review_required"}', trim($unavailable->getDisplay()));
    }

    public function testMultiReviewCommandReturnsOnlyReviewSectionsFromOneBoundedRequest(): void
    {
        $raw = str_replace(
            ['Extinguido o incendio forestal do concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia', '<p>A Consellería do Medio Rural informa que o incendio rexistrado no concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia, quedou extinguido ás 13,10 horas de hoxe.</p><p>Este lume finalmente afectou unha superficie de 25,47 hectáreas.</p>'],
            ['Medio rural informa da situación dos lumes forestais con datos recollidos ata as 20,30 h. de hoxe', '<p>A Consellería do Medio Rural informa da situación dos incendios forestais rexistrados en Galicia con datos recollidos ata as 20,30 horas de hoxe.</p><h2>LUGO</h2><p><strong>Extinguido Concello Ficticio</strong></p><p>Texto ficticio para revisión.</p>'],
            self::article(),
        );
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use ($raw): MockResponse {
            self::assertSame('GET', $method);
            self::assertSame(self::URL, $url);
            self::assertSame(0, $options['max_redirects']);
            self::assertTrue($options['verify_host']);
            self::assertTrue($options['verify_peer']);

            return self::response($raw);
        });
        $command = new CommandTester(new ReadXuntaArchivedMultiNoticeCommand(self::reader($http)));
        self::assertSame(0, $command->execute(['url' => self::URL]));
        $result = json_decode($command->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('historical_multi_notice_review', $result['evidence_type']);
        self::assertSame(1, $result['section_count']);
        self::assertTrue($result['sections'][0]['review_required']);
        self::assertSame(hash('sha256', $raw), $result['sha256']);
        self::assertStringNotContainsString('Texto ficticio', $command->getDisplay());
        self::assertSame(1, $http->getRequestsCount());
    }

    public function testMultiReviewCannotFetchInProductionOrWithUntrustedUrl(): void
    {
        $http = new MockHttpClient(self::response(self::article()));
        $command = new CommandTester(new ReadXuntaArchivedMultiNoticeCommand(self::reader($http, 'prod')));
        self::assertSame(1, $command->execute(['url' => self::URL]));
        self::assertSame('{"status":"unavailable_or_review_required"}', trim($command->getDisplay()));
        $command = new CommandTester(new ReadXuntaArchivedMultiNoticeCommand(self::reader($http)));
        self::assertSame(1, $command->execute(['url' => 'https://example.com/012345']));
        self::assertSame('{"status":"unavailable_or_review_required"}', trim($command->getDisplay()));
        self::assertSame(0, $http->getRequestsCount());
    }

    private static function reader(MockHttpClient $http, string $environment = 'test'): XuntaArchivedNoticeReader
    {
        return new XuntaArchivedNoticeReader($http, new XuntaArchivedNoticeContract(new OfficialNoticeClock()), $environment, new MockClock('2027-01-01T19:00:00Z'));
    }

    private static function response(string $raw): MockResponse
    {
        return new MockResponse($raw, ['http_code' => 200, 'response_headers' => ['Content-Type: text/html; charset=UTF-8']]);
    }

    private static function article(): string
    {
        return '<!DOCTYPE html><html><head><meta property="og:url" content="https://www.xunta.gal/notas-de-prensa/-/nova/012345/aviso-ficticio?langId=gl_ES"><meta property="og:site_name" content="Xunta de Galicia"></head><body><div id="audioContido"><h2 class="contedor__ext__titulo">Extinguido o incendio forestal do concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia</h2><div id="dataOculta">2026-10-19</div><div class="contedor__ext__corpo"><p>Santiago de Compostela, 19 de outubro de 2026</p><p>A Consellería do Medio Rural informa que o incendio rexistrado no concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia, quedou extinguido ás 13,10 horas de hoxe.</p><p>Este lume finalmente afectou unha superficie de 25,47 hectáreas.</p></div><div class="contedor__ext__etiquetas"><a href="https://www.xunta.gal/gl/notas-de-prensa?departamento=Taxonomias/Web/Novas/Departamentos/Medio_Rural/">Medio Rural</a></div><div class="contedor__ext__ultima__modificacion"><div>Data de actualización: <span>19/10/2026</span></div></div></div></body></html>';
    }
}
