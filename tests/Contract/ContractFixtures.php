<?php

declare(strict_types=1);

namespace RoundlyConsulting\Qr\Tests\Contract;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use RoundlyConsulting\Crypto\Otp\OtpAlgorithm;
use RoundlyConsulting\Money\Money;
use RoundlyConsulting\Qr\Banking\Bic;
use RoundlyConsulting\Qr\Banking\CreditorReference;
use RoundlyConsulting\Qr\Banking\Iban;
use RoundlyConsulting\Qr\Compression\Lzma\LzmaEncoder;
use RoundlyConsulting\Qr\Contracts\Payload;
use RoundlyConsulting\Qr\DataTransferObjects\EncodeOptions;
use RoundlyConsulting\Qr\DataTransferObjects\PayloadRequirements;
use RoundlyConsulting\Qr\DataTransferObjects\SvgOptions;
use RoundlyConsulting\Qr\Encoder\Capacity;
use RoundlyConsulting\Qr\Encoder\Encoder;
use RoundlyConsulting\Qr\Encoder\Segment;
use RoundlyConsulting\Qr\Encoder\Segmenter;
use RoundlyConsulting\Qr\Encoder\ShiftJis;
use RoundlyConsulting\Qr\Enums\BySquare\BySquareVersion;
use RoundlyConsulting\Qr\Enums\BySquare\DirectDebitScheme;
use RoundlyConsulting\Qr\Enums\BySquare\DirectDebitType;
use RoundlyConsulting\Qr\Enums\BySquare\Month;
use RoundlyConsulting\Qr\Enums\BySquare\Periodicity;
use RoundlyConsulting\Qr\Enums\DataUriEncoding;
use RoundlyConsulting\Qr\Enums\EciMode;
use RoundlyConsulting\Qr\Enums\EpcCharset;
use RoundlyConsulting\Qr\Enums\EpcVersion;
use RoundlyConsulting\Qr\Enums\ErrorCorrection;
use RoundlyConsulting\Qr\Enums\FinderStyle;
use RoundlyConsulting\Qr\Enums\Mode;
use RoundlyConsulting\Qr\Enums\ModuleStyle;
use RoundlyConsulting\Qr\Enums\Segmentation;
use RoundlyConsulting\Qr\Enums\Sensitivity;
use RoundlyConsulting\Qr\Enums\SmsFormat;
use RoundlyConsulting\Qr\Enums\WifiSecurity;
use RoundlyConsulting\Qr\Exceptions\BySquareDecodeException;
use RoundlyConsulting\Qr\Exceptions\CorruptLzmaStreamException;
use RoundlyConsulting\Qr\Exceptions\DataTooLongException;
use RoundlyConsulting\Qr\Exceptions\InvalidBicException;
use RoundlyConsulting\Qr\Exceptions\InvalidColorException;
use RoundlyConsulting\Qr\Exceptions\InvalidCreditorReferenceException;
use RoundlyConsulting\Qr\Exceptions\InvalidIbanException;
use RoundlyConsulting\Qr\Exceptions\InvalidOptionException;
use RoundlyConsulting\Qr\Exceptions\InvalidPayloadException;
use RoundlyConsulting\Qr\Exceptions\InvalidQrConfigException;
use RoundlyConsulting\Qr\Exceptions\MatrixDecodeException;
use RoundlyConsulting\Qr\Exceptions\PaymentPayloadTooLongException;
use RoundlyConsulting\Qr\Exceptions\QrException;
use RoundlyConsulting\Qr\Exceptions\UnencodableCharacterException;
use RoundlyConsulting\Qr\Exceptions\UnsupportedCurrencyException;
use RoundlyConsulting\Qr\Facades\Qr;
use RoundlyConsulting\Qr\Payloads\Email;
use RoundlyConsulting\Qr\Payloads\Geo;
use RoundlyConsulting\Qr\Payloads\Otpauth;
use RoundlyConsulting\Qr\Payloads\Payments\BySquare\BankAccount;
use RoundlyConsulting\Qr\Payloads\Payments\BySquare\Base32Hex;
use RoundlyConsulting\Qr\Payloads\Payments\BySquare\Beneficiary;
use RoundlyConsulting\Qr\Payloads\Payments\BySquare\Deburr;
use RoundlyConsulting\Qr\Payloads\Payments\BySquare\DirectDebitDetails;
use RoundlyConsulting\Qr\Payloads\Payments\BySquare\PayBySquare;
use RoundlyConsulting\Qr\Payloads\Payments\BySquare\Payment;
use RoundlyConsulting\Qr\Payloads\Payments\BySquare\StandingOrderDetails;
use RoundlyConsulting\Qr\Payloads\Payments\Epc\EpcPayment;
use RoundlyConsulting\Qr\Payloads\Phone;
use RoundlyConsulting\Qr\Payloads\Sms;
use RoundlyConsulting\Qr\Payloads\Text;
use RoundlyConsulting\Qr\Payloads\Url;
use RoundlyConsulting\Qr\Payloads\VCard;
use RoundlyConsulting\Qr\Payloads\Wifi;
use RoundlyConsulting\Qr\Svg\SvgRenderer;
use RoundlyConsulting\Qr\Tests\Support\Corpus;
use RoundlyConsulting\Qr\ValueObjects\Color;
use RoundlyConsulting\Qr\ValueObjects\EncodingInfo;
use RoundlyConsulting\Qr\ValueObjects\Svg;
use Throwable;

/**
 * The wire contracts the Rust twin (`qr-for-rust-laravel`) is held to, generated here because
 * PHP is the reference: symbols, segmentation, SVG markup, HTTP headers, payload strings, the
 * payment codes, the LZMA streams, banking validation and the mbstring tables the twin embeds.
 * Every value is built from the package's own API, so the committed files always say what PHP
 * does today. Byte strings that need not be UTF-8 are written as hex.
 *
 * `QR_REGENERATE_CONTRACT=1` rewrites the files.
 */
final class ContractFixtures
{
    public const string DIRECTORY = __DIR__.'/../Fixtures/contract';

    /**
     * @return array<string, Closure(): array<string, mixed>>
     */
    public static function builders(): array
    {
        return [
            'matrices' => self::matrices(...),
            'segments' => self::segments(...),
            'charsets' => self::charsets(...),
            'svg' => self::svg(...),
            'responses' => self::responses(...),
            'payloads' => self::payloads(...),
            'url-email' => self::urlEmail(...),
            'epc' => self::epc(...),
            'bysquare' => self::bySquare(...),
            'lzma' => self::lzma(...),
            'banking' => self::banking(...),
            'colors' => self::colors(...),
            'deburr' => self::deburr(...),
            'errors' => self::errors(...),
        ];
    }

    public static function path(string $name): string
    {
        return self::DIRECTORY.'/'.$name.'.json';
    }

    /**
     * @param  array<string, mixed>  $fixture
     */
    public static function encode(array $fixture): string
    {
        return json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    // ── matrices ────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function matrices(): array
    {
        $encoder = new Encoder;
        $cases = [];
        $levels = [ErrorCorrection::Low, ErrorCorrection::Medium, ErrorCorrection::Quartile, ErrorCorrection::High];

        // Every version once, the four levels in turn, at a forced version with mixed content.
        for ($version = 1; $version <= 40; $version++) {
            $ecc = $levels[$version % 4];
            $length = intdiv(intdiv(Capacity::dataBits($version, $ecc), 8) * 3, 5);
            $data = substr(str_repeat('Rust QR 2026-12-05 0123456789 https://roundly-consulting.com/qr?v=', 200), 0, max(1, $length));
            $cases[] = self::matrixCase($encoder, sprintf('version %02d %s', $version, $ecc->value), $data, new EncodeOptions($ecc, $version, $version, boostErrorCorrection: $version % 3 === 0));
        }

        // Automatic version selection at the capacity edges, with and without the boost.
        foreach ([[ErrorCorrection::Medium, 14], [ErrorCorrection::Low, 17], [ErrorCorrection::High, 7], [ErrorCorrection::Quartile, 11]] as [$ecc, $bytes]) {
            foreach ([true, false] as $boost) {
                $cases[] = self::matrixCase($encoder, sprintf('auto %s %d bytes boost %s', $ecc->value, $bytes, $boost ? 'on' : 'off'), str_repeat('x', $bytes), new EncodeOptions($ecc, boostErrorCorrection: $boost));
            }
        }

        // Every forced mask at version 3 and 8.
        foreach ([3, 8] as $version) {
            for ($mask = 0; $mask < 8; $mask++) {
                $cases[] = self::matrixCase($encoder, sprintf('version %d mask %d', $version, $mask), 'MASK TEST '.$version.' '.str_repeat('42', $version * 3), new EncodeOptions(ErrorCorrection::Medium, $version, $version, $mask, false));
            }
        }

        $inputs = [
            'empty' => '',
            'numeric' => '01234567890123456789',
            'alphanumeric' => 'HELLO WORLD $%*+-./:',
            'mixed' => 'Invoice 2026-0042: 1234567890 EUR / Příliš žluťoučký kůň',
            'url' => 'https://example.com/path?q=1&r=TWO#frag',
            'utf-8' => 'Ďakujeme — 谢谢 — 🙂',
            'kanji' => '漢字テスト点茗',
            'kanji mixed' => 'ABC漢字123テスト',
            'binary' => "\x00\x01\x02\xff\xfe\x80 binary",
            'latin-1 bytes' => "caf\xe9 cr\xe8me",
        ];

        foreach ($inputs as $name => $data) {
            foreach ([EciMode::Auto, EciMode::Always, EciMode::Never] as $eci) {
                foreach ([false, true] as $kanji) {
                    $cases[] = self::matrixCase($encoder, sprintf('%s eci %s kanji %s', $name, $eci->value, $kanji ? 'on' : 'off'), $data, new EncodeOptions(eci: $eci, kanji: $kanji));
                }
            }

            foreach ([Segmentation::Single, Segmentation::Byte] as $segmentation) {
                $cases[] = self::matrixCase($encoder, sprintf('%s %s', $name, $segmentation->value), $data, new EncodeOptions(ErrorCorrection::Quartile, segmentation: $segmentation, kanji: true));
            }
        }

        // The largest input, the capacity errors and an input too long for any symbol.
        $cases[] = self::matrixCase($encoder, 'max numeric', str_repeat('7', 7089), new EncodeOptions(ErrorCorrection::Low));
        $cases[] = self::matrixCase($encoder, 'too long for version 2', str_repeat('A', 100), new EncodeOptions(ErrorCorrection::High, 1, 2));
        $cases[] = self::matrixCase($encoder, 'count overflow', str_repeat('b', 300), new EncodeOptions(ErrorCorrection::Low, 1, 9));
        $cases[] = self::matrixCase($encoder, 'too long numeric', str_repeat('7', 7090), new EncodeOptions(ErrorCorrection::Low));
        $cases[] = self::matrixCase($encoder, 'too long bytes', str_repeat('x', 3000), new EncodeOptions(ErrorCorrection::Low));
        $cases[] = self::matrixCase($encoder, 'too long kanji', str_repeat('漢', 1900), new EncodeOptions(ErrorCorrection::High, kanji: true));

        return ['cases' => $cases];
    }

    /**
     * @return array<string, mixed>
     */
    private static function matrixCase(Encoder $encoder, string $name, string $data, EncodeOptions $options): array
    {
        $case = [
            'name' => $name,
            'data' => bin2hex($data),
            'options' => [
                'errorCorrection' => $options->errorCorrection->value,
                'minVersion' => $options->minVersion,
                'maxVersion' => $options->maxVersion,
                'mask' => $options->mask,
                'boost' => $options->boostErrorCorrection,
                'eci' => $options->eci->value,
                'segmentation' => $options->segmentation->value,
                'kanji' => $options->kanji,
            ],
            'fits' => $encoder->fits($data, $options),
        ];

        try {
            $matrix = $encoder->encode($data, $options);
        } catch (QrException $e) {
            return $case + ['error' => self::error($e)];
        }

        return $case + ['info' => self::info($matrix->info()), 'rows' => $matrix->rows()];
    }

    /**
     * @return array<string, mixed>
     */
    private static function info(EncodingInfo $info): array
    {
        return [
            'version' => $info->version,
            'errorCorrection' => $info->errorCorrection->value,
            'mask' => $info->mask,
            'segments' => array_map(static fn ($segment): array => [
                'mode' => $segment->mode->key(),
                'characterCount' => $segment->characterCount,
                'bitLength' => $segment->bitLength,
            ], $info->segments),
            'dataBits' => $info->dataBits,
            'capacityBits' => $info->capacityBits,
            'eciDesignator' => $info->eciDesignator,
            'maskPenalties' => $info->maskPenalties,
            'errorCorrectionBoosted' => $info->errorCorrectionBoosted,
        ];
    }

    // ── segments ────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function segments(): array
    {
        $inputs = [
            '', '0', '12', '123', '1234', 'A', 'AB', 'ABC', 'a', 'Hello, World!', 'HELLO WORLD',
            '0123456789012345678901234567890123456789', 'ABC123DEF456', 'abc123def456ghi',
            '1234567ABCDEFGH', 'TEL:+421900123456', 'https://EXAMPLE.COM/12345678901234567890',
            'Příliš žluťoučký kůň úpěl ďábelské ódy 2026', '€100,00', 'ZXY 98765 Kč', '漢字', '漢字ABC123テスト',
            'テスト1234567890テスト', '点茗', 'A漢B字C', "\u{FEFF}otpauth://totp/x", 'mixed 12345 ABCDE 漢字 ßüé',
            str_repeat('9', 30).str_repeat('Z', 30).str_repeat('z', 30),
        ];
        $cases = [];

        foreach ($inputs as $input) {
            foreach ([1, 10, 27] as $version) {
                foreach ([false, true] as $kanji) {
                    foreach ([Segmentation::Optimal, Segmentation::Single, Segmentation::Byte] as $strategy) {
                        $cases[] = [
                            'input' => $input,
                            'version' => $version,
                            'kanji' => $kanji,
                            'strategy' => $strategy->value,
                            'segments' => array_map(static fn (Segment $segment): array => [
                                'mode' => $segment->mode->key(),
                                'characterCount' => $segment->characterCount,
                                'bits' => $segment->bits,
                            ], Segmenter::segment($input, $strategy, $version, $kanji)),
                        ];
                    }
                }
            }
        }

        $errors = [];

        foreach (['numeric' => ['12a4', static fn (string $v): Segment => Segment::numeric($v)], 'alphanumeric' => ['ABc', static fn (string $v): Segment => Segment::alphanumeric($v)], 'kanji' => ['漢a', static fn (string $v): Segment => Segment::kanji($v)]] as $mode => [$input, $make]) {
            $errors[] = ['mode' => $mode, 'input' => $input] + self::attempt(static fn (): string => $make($input)->bits);
        }

        foreach ([0, 26, 127, 128, 16383, 16384, 999999, 1000000, -1] as $designator) {
            $errors[] = ['mode' => 'eci', 'input' => (string) $designator] + self::attempt(static fn (): string => Segment::eci($designator)->bits);
        }

        return ['cases' => $cases, 'direct' => $errors];
    }

    // ── charsets ────────────────────────────────────────────────────────────

    /**
     * The mbstring conversions the encoder and the EPC payload depend on, as tables: every
     * kanji-mode value with the character it stands for, and every ISO-8859 byte with the
     * character it decodes to (null when that character does not encode back to the byte).
     *
     * @return array<string, mixed>
     */
    public static function charsets(): array
    {
        $kanji = [];

        foreach ([[0x8140, 0x9FFC], [0xE040, 0xEBBF]] as [$from, $to]) {
            for ($code = $from; $code <= $to; $code++) {
                $character = (string) mb_convert_encoding(chr($code >> 8).chr($code & 0xFF), 'UTF-8', 'SJIS');
                $value = ShiftJis::kanjiValue($character);

                if ($value !== null && ShiftJis::fromKanjiValue($value) === $character) {
                    $kanji[] = sprintf('%04x %s', $value, $character);
                }
            }
        }

        $iso = [];

        foreach (EpcCharset::cases() as $charset) {
            if ($charset === EpcCharset::Utf8) {
                continue;
            }

            $bytes = [];

            for ($byte = 0; $byte < 256; $byte++) {
                $character = (string) mb_convert_encoding(chr($byte), 'UTF-8', $charset->mbEncoding());
                $bytes[] = mb_convert_encoding($character, $charset->mbEncoding(), 'UTF-8') === chr($byte) ? $character : null;
            }

            $iso[$charset->value] = $bytes;
        }

        return ['kanji' => array_values(array_unique($kanji)), 'iso8859' => $iso];
    }

    // ── svg ─────────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function svg(): array
    {
        $encoder = new Encoder;
        $renderer = new SvgRenderer;
        $matrices = [
            'hello' => $encoder->encode('HELLO WORLD', new EncodeOptions(ErrorCorrection::Quartile, mask: 2, boostErrorCorrection: false)),
            'url' => $encoder->encode('https://roundly-consulting.com/open-source/docs/qr-for-rust-laravel', new EncodeOptions(ErrorCorrection::Medium)),
        ];
        $styles = [
            'default' => new SvgOptions,
            'responsive' => new SvgOptions(size: null),
            'margin 0' => new SvgOptions(size: 100, margin: 0),
            'margin 7' => new SvgOptions(size: 8192, margin: 7),
            'colours' => new SvgOptions(foreground: new Color('rgb(10, 20, 30)'), background: new Color('AliceBlue')),
            'transparent' => new SvgOptions(background: new Color('transparent')),
            'current colour' => new SvgOptions(foreground: new Color('currentColor')),
            'rounded 0.5' => new SvgOptions(moduleStyle: ModuleStyle::Rounded),
            'rounded 0.35' => new SvgOptions(moduleStyle: ModuleStyle::Rounded, moduleRadius: 0.35),
            'rounded 0.1' => new SvgOptions(moduleStyle: ModuleStyle::Rounded, moduleRadius: 0.1),
            'rounded 0.0625' => new SvgOptions(moduleStyle: ModuleStyle::Rounded, moduleRadius: 0.0625),
            'rounded 0.123456' => new SvgOptions(moduleStyle: ModuleStyle::Rounded, moduleRadius: 0.123456),
            'dots 0.4' => new SvgOptions(moduleStyle: ModuleStyle::Dots, moduleRadius: 0.4),
            'dots 0.5' => new SvgOptions(moduleStyle: ModuleStyle::Dots),
            'dots 0.0005' => new SvgOptions(moduleStyle: ModuleStyle::Dots, moduleRadius: 0.0005),
            'dots 0.3333' => new SvgOptions(moduleStyle: ModuleStyle::Dots, moduleRadius: 0.3333, finderStyle: FinderStyle::Rounded),
            'rounded finders' => new SvgOptions(finderStyle: FinderStyle::Rounded),
            'rounded both' => new SvgOptions(moduleStyle: ModuleStyle::Rounded, moduleRadius: 0.25, finderStyle: FinderStyle::Rounded),
            'finder colour' => new SvgOptions(size: null, margin: 2, background: new Color('transparent'), finderColor: new Color('#0A58CA')),
            'finder same colour' => new SvgOptions(finderColor: new Color('#000000')),
            'finder colour rounded' => new SvgOptions(moduleStyle: ModuleStyle::Rounded, finderStyle: FinderStyle::Rounded, finderColor: new Color('red')),
            'xml declaration' => new SvgOptions(xmlDeclaration: true),
        ];
        $renders = [];

        foreach ($matrices as $matrix => $qr) {
            foreach ($styles as $style => $options) {
                $renders[] = ['matrix' => $matrix, 'style' => $style, 'svg' => $renderer->render($qr, $options, 'QR code')->toString()];
            }
        }

        $titles = [];

        foreach ([
            ['QR code', null],
            ['Scan & pay <now> "quoted" \'single\'', 'Line one'."\n".'line two'],
            ["Controls \x01\x08\x0B\x0C\x1F and \u{FFFE}\u{FFFF} gone, tab\tkept", "\r\n\t"],
            ['', ''],
            ['Ľúbostné 漢字 🙂', 'desc & more'],
        ] as [$title, $description]) {
            $titles[] = ['title' => $title, 'description' => $description, 'svg' => $renderer->render($matrices['hello'], new SvgOptions, $title, $description, Sensitivity::Public)->toString()];
        }

        $svg = $renderer->render($matrices['hello'], new SvgOptions, 'Pay "now" & <then>', 'A description');

        $views = [
            'toString' => $svg->toString(),
            'toHtml' => $svg->withXmlDeclaration()->toHtml(),
            'withXmlDeclaration' => $svg->withXmlDeclaration()->toString(),
            'dataUriPercent' => $svg->toDataUri(DataUriEncoding::Percent),
            'dataUriBase64' => $svg->toDataUri(DataUriEncoding::Base64),
            'imgTag' => $svg->toImgTag()->toHtml(),
            'imgTagAlt' => $svg->toImgTag('Alt & "text"', ['class' => 'qr mx-auto', 'data-id' => 42, 'aria-hidden' => true, 'id' => 'x<y', 'style' => 'width: 1.5em', 'data-off' => false])->toHtml(),
            'imgTagResponsive' => $renderer->render($matrices['hello'], new SvgOptions(size: null), 'T')->toImgTag()->toHtml(),
            'withAttributes' => $svg->withAttributes(['class' => 'a "b"', 'aria-label' => 'Replaced <label>', 'data-x-1' => 1.5])->toString(),
            'etag' => $svg->etag(),
            'etagXml' => $svg->withXmlDeclaration()->etag(),
            'cachePayload' => $svg->toCachePayload(),
            'cachePayloadResponsive' => $renderer->render($matrices['hello'], new SvgOptions(size: null, xmlDeclaration: true), 'T')->toCachePayload(),
        ];

        $attributeErrors = [];

        foreach (['onload', 'href', 'data-', 'aria-', 'Class', 'data-A', 'aria-1', 'style ', 'xlink:href'] as $name) {
            $attributeErrors[] = ['name' => $name] + self::attempt(static fn (): string => $svg->withAttributes([$name => 'x'])->toString());
        }

        $escape = [];

        foreach (['plain', '<&>"\'', "a\x00b\x07c\td\ne\rf", "\u{FFFE}x\u{FFFF}y\u{FFFD}", '&amp; already', 'Ünïcödé 漢字'] as $value) {
            $escape[] = ['input' => $value, 'escaped' => Svg::escape($value)];
        }

        $escape[] = ['input' => bin2hex("bad \xC3\x28 utf8"), 'hex' => true, 'escaped' => Svg::escape("bad \xC3\x28 utf8")];

        $pending = [];

        foreach ([
            'text' => static fn () => Qr::text('Hello'),
            'url' => static fn () => Qr::url('https://example.com/a?b=c'),
            'otpauth' => static fn () => Qr::otpauth('otpauth://totp/Acme:jane?secret=JBSWY3DPEHPK3PXP&issuer=Acme'),
            'styled' => static fn () => Qr::text('Styled')->size(null)->margin(1)->foreground('#123')->background('none')->moduleStyle(ModuleStyle::Rounded, 0.3)->finderStyle(FinderStyle::Rounded, 'navy')->title('My title')->description('My description')->xmlDeclaration(),
            'empty title' => static fn () => Qr::text('Empty')->title('')->description(''),
        ] as $name => $make) {
            $pending[] = ['name' => $name, 'svg' => $make()->svg()->toString()];
        }

        return ['renders' => $renders, 'titles' => $titles, 'views' => $views, 'attributeErrors' => $attributeErrors, 'escape' => $escape, 'pending' => $pending];
    }

    // ── responses ───────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function responses(): array
    {
        $headers = static fn ($response): array => [
            'status' => $response->getStatusCode(),
            'content-type' => $response->headers->get('Content-Type'),
            'x-content-type-options' => $response->headers->get('X-Content-Type-Options'),
            'content-security-policy' => $response->headers->get('Content-Security-Policy'),
            'content-disposition' => $response->headers->get('Content-Disposition'),
            'cache-control' => $response->headers->get('Cache-Control'),
            'etag' => $response->headers->get('ETag'),
            'pragma' => $response->headers->get('Pragma'),
            'body' => $response->getContent(),
        ];

        $cases = [];

        foreach ([
            'public' => Qr::url('https://example.com'),
            'personal' => Qr::email('a@b.co'),
            'secret' => Qr::otpauth('otpauth://totp/A:b?secret=JBSWY3DP'),
        ] as $name => $pending) {
            $cases[] = ['name' => $name, 'response' => $headers($pending->toResponse(new Request))];
        }

        config(['qr.response.max_age' => 600, 'qr.response.immutable' => true]);
        $cases[] = ['name' => 'public immutable 600', 'response' => $headers(Qr::url('https://example.com')->toResponse(new Request))];
        $cases[] = ['name' => 'personal 600', 'response' => $headers(Qr::email('a@b.co')->toResponse(new Request))];
        config(['qr.response.max_age' => 86400, 'qr.response.immutable' => false]);

        $svg = Qr::text('Download me')->svg();
        $downloads = [];

        foreach (['qr-code.svg', 'invoice-42.svg', 'Faktúra 2026/42.svg', 'a"b\\c.svg', 'žluťoučký kůň.svg', '%41 50%.svg', 'spaces in name.svg', '漢字.svg', "tab\tname.svg", '日本', '😀'] as $filename) {
            $downloads[] = ['filename' => $filename, 'content-disposition' => $svg->download($filename)->headers->get('Content-Disposition')];
        }

        return ['cases' => $cases, 'downloads' => $downloads];
    }

    // ── payloads ────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function payloads(): array
    {
        $secret = 'JBSWY3DPEHPK3PXP';
        $cases = [];

        $payloads = [
            // Text
            'text plain' => static fn (): Payload => new Text('Hello world'),
            'text empty' => static fn (): Payload => new Text(''),
            'text otpauth' => static fn (): Payload => new Text('otpauth://totp/A:b?secret='.$secret),
            'text otpauth bom' => static fn (): Payload => new Text("\u{FEFF}\u{00A0} \tOTPAUTH-MIGRATION://offline?data=x"),
            'text wifi' => static fn (): Payload => new Text("\u{2003}WiFi:T:WPA;S:x;P:12345678;;"),
            'text wifi nul' => static fn (): Payload => new Text("\0\u{200B}wifi:x"),
            'text not secret' => static fn (): Payload => new Text('see otpauth://x'),
            'text binary' => static fn (): Payload => new Text("\xff\xfeotpauth:"),
            'text mongolian space' => static fn (): Payload => new Text("\u{180E}wifi:x"),
            'text next line' => static fn (): Payload => new Text("\u{0085}wifi:x"),
            'text zero width joiner' => static fn (): Payload => new Text("\u{200D}wifi:x"),
            // Url
            'url https' => static fn (): Payload => new Url('https://example.com/path?q=1#f'),
            'url user port' => static fn (): Payload => new Url('http://user:pa@ss@Example.COM:8080/x'),
            'url ipv6' => static fn (): Payload => new Url('https://[2001:db8::1]:443/'),
            'url idn' => static fn (): Payload => new Url('https://köln.de/straße'),
            'url mailto allowed' => static fn (): Payload => new Url('mailto:a@b.co', ['mailto']),
            'url otpauth allowed' => static fn (): Payload => new Url('otpauth://totp/A:b?secret='.$secret, ['otpauth']),
            'url wifi allowed' => static fn (): Payload => new Url('WIFI:T:WPA;S:x;P:y;;', ['wifi']),
            'url javascript' => static fn (): Payload => new Url('javascript:alert(1)'),
            'url javascript allowed' => static fn (): Payload => new Url('JavaScript:alert(1)', ['JAVASCRIPT']),
            'url empty' => static fn (): Payload => new Url(''),
            'url too long' => static fn (): Payload => new Url('https://example.com/'.str_repeat('a', 4077)),
            'url max length' => static fn (): Payload => new Url('https://example.com/'.str_repeat('a', 4076)),
            'url space' => static fn (): Payload => new Url('https://example.com/a b'),
            'url backslash' => static fn (): Payload => new Url('https://evil.example\\@bank.example/'),
            'url backslash custom' => static fn (): Payload => new Url('foo://a\\b@c/', ['foo']),
            'url no host' => static fn (): Payload => new Url('https:///path'),
            'url relative' => static fn (): Payload => new Url('//example.com/x'),
            'url no scheme' => static fn (): Payload => new Url('example.com'),
            'url bad port' => static fn (): Payload => new Url('https://example.com:99999/'),
            'url port letters' => static fn (): Payload => new Url('https://example.com:8a/'),
            'url only scheme' => static fn (): Payload => new Url('https:'),
            'url ftp' => static fn (): Payload => new Url('ftp://files.example.com/a', ['ftp']),
            'url custom no host' => static fn (): Payload => new Url('tel:+421900', ['tel']),
            // Email
            'email plain' => static fn (): Payload => new Email('jana@example.com'),
            'email subject body' => static fn (): Payload => new Email('jana@example.com', 'Hello & welcome', "Line 1\nŽluťoučký"),
            'email empty subject' => static fn (): Payload => new Email('jana@example.com', '', null),
            'email special local' => static fn (): Payload => new Email('x?bcc=evil&y=1@example.com'),
            'email quoted comma' => static fn (): Payload => new Email('"x,a@evil.com,"@example.com'),
            'email unicode' => static fn (): Payload => new Email('jána@example.sk'),
            'email invalid' => static fn (): Payload => new Email('not-an-email'),
            'email empty' => static fn (): Payload => new Email(''),
            // Phone + Sms
            'phone' => static fn (): Payload => new Phone('+421 900 (123) 456-78.9/0'),
            'phone nbsp' => static fn (): Payload => new Phone("+421\u{00A0}900\u{2009}123"),
            'phone short' => static fn (): Payload => new Phone('12'),
            'phone letters' => static fn (): Payload => new Phone('+421 abc'),
            'phone empty' => static fn (): Payload => new Phone(' - '),
            'sms smsto' => static fn (): Payload => new Sms('+421900123456', 'Hi: there'),
            'sms uri' => static fn (): Payload => new Sms('+421900123456', 'Ahoj & čau?', SmsFormat::Uri),
            'sms no message' => static fn (): Payload => new Sms('0900 123 456', ''),
            'sms uri no message' => static fn (): Payload => new Sms('0900 123 456', null, SmsFormat::Uri),
            // Wifi
            'wifi wpa' => static fn (): Payload => new Wifi('Home', 'secret-pass'),
            'wifi escaped' => static fn (): Payload => new Wifi('My;Net,"x":\\', 'pa;ss:w"o,rd\\', WifiSecurity::Wpa, true),
            'wifi hex looking' => static fn (): Payload => new Wifi('CAFE', 'deadbeef12'),
            'wifi wep' => static fn (): Payload => new Wifi('Old', 'abc', WifiSecurity::Wep),
            'wifi sae' => static fn (): Payload => new Wifi('New', 'x', WifiSecurity::Sae),
            'wifi open' => static fn (): Payload => new Wifi('Cafe', null, WifiSecurity::None, true),
            'wifi open with password' => static fn (): Payload => new Wifi('Cafe', 'x', WifiSecurity::None),
            'wifi no password' => static fn (): Payload => new Wifi('Home', null),
            'wifi short' => static fn (): Payload => new Wifi('Home', '1234567'),
            'wifi long' => static fn (): Payload => new Wifi('Home', str_repeat('p', 64)),
            'wifi multibyte' => static fn (): Payload => new Wifi('Home', 'žžžž'),
            'wifi ssid long' => static fn (): Payload => new Wifi(str_repeat('s', 33), 'secret-pass'),
            'wifi ssid empty' => static fn (): Payload => new Wifi('', 'secret-pass'),
            'wifi hex wpa' => static fn (): Payload => Wifi::withHexKey('Home', str_repeat('aB', 32)),
            'wifi hex wep' => static fn (): Payload => Wifi::withHexKey('Old', '0123456789', WifiSecurity::Wep, true),
            'wifi hex bad length' => static fn (): Payload => Wifi::withHexKey('Home', str_repeat('a', 63)),
            'wifi hex not hex' => static fn (): Payload => Wifi::withHexKey('Old', '012345678g', WifiSecurity::Wep),
            'wifi hex sae' => static fn (): Payload => Wifi::withHexKey('New', str_repeat('a', 64), WifiSecurity::Sae),
            // VCard
            'vcard minimal' => static fn (): Payload => new VCard('Jana Nováková'),
            'vcard full' => static fn (): Payload => new VCard(
                name: 'Jana Nováková, PhD.',
                organization: 'Roundly; s.r.o.',
                title: 'CTO\\Founder',
                phones: ['+421 900 123 456', '02/123 45'],
                emails: ['jana@example.com', 'j@example.sk'],
                url: "https://example.com/a b\x7F\tc",
                address: "Hlavná 1\r\nKošice",
                note: "Line\rnote, with; stuff",
                familyName: ' Nováková ',
                givenName: 'Jana',
                additionalNames: null,
                honorificPrefixes: 'Ing.',
                honorificSuffixes: 'PhD.',
            ),
            'vcard blank name' => static fn (): Payload => new VCard('  '),
            'vcard long name' => static fn (): Payload => new VCard(str_repeat('ž', 256)),
            'vcard long part' => static fn (): Payload => new VCard('x', givenName: str_repeat('a', 256)),
            'vcard bad email' => static fn (): Payload => new VCard('x', emails: ['nope']),
            'vcard bad phone' => static fn (): Payload => new VCard('x', phones: ['12']),
            // Geo
            'geo' => static fn (): Payload => new Geo(48.1485965, 17.1077478),
            'geo rounding' => static fn (): Payload => new Geo(-0.00000004, 179.99999995),
            'geo integers' => static fn (): Payload => new Geo(90.0, -180.0),
            'geo negative zero' => static fn (): Payload => new Geo(-0.0, 0.123456789),
            'geo out of range' => static fn (): Payload => new Geo(90.0000001, 0.0),
            'geo nan' => static fn (): Payload => new Geo(0.0, NAN),
            'geo infinite' => static fn (): Payload => new Geo(INF, 0.0),
            // Otpauth
            'otpauth uri' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/Acme:jane@example.com?secret='.$secret.'&issuer=Acme'),
            'otpauth uri encoded colon' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/Acme%3A%20Admin:user?secret='.$secret),
            'otpauth uri percent colon' => static fn (): Payload => Otpauth::fromUri('otpauth://TOTP/Acme%3auser?secret='.$secret),
            'otpauth uri no issuer' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/user?secret='.$secret.'&ISSUER=Query'),
            'otpauth uri hotp' => static fn (): Payload => Otpauth::fromUri('otpauth://hotp/x:y?secret='.$secret.'&counter=0'),
            'otpauth uri hotp no counter' => static fn (): Payload => Otpauth::fromUri('otpauth://hotp/x:y?secret='.$secret),
            'otpauth uri bad type' => static fn (): Payload => Otpauth::fromUri('otpauth://motp/x:y?secret='.$secret),
            'otpauth uri no secret' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?issuer=x'),
            'otpauth uri bad secret' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?secret=11111'),
            'otpauth uri no account' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:?secret='.$secret),
            'otpauth uri bad algorithm' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?secret='.$secret.'&algorithm=MD5'),
            'otpauth uri sha512' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?secret='.$secret.'&algorithm=SHA512&digits=8&period=60'),
            'otpauth uri digits' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?secret='.$secret.'&digits=11'),
            'otpauth uri period zero' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?secret='.$secret.'&period=0'),
            'otpauth uri period huge' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?secret='.$secret.'&period=1234567890123456789'),
            'otpauth uri not otpauth' => static fn (): Payload => Otpauth::fromUri('https://example.com'),
            'otpauth uri too long' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?secret='.$secret.'&x='.str_repeat('a', 1000)),
            'otpauth uri newline' => static fn (): Payload => Otpauth::fromUri('otpauth://totp/x:y?secret='.$secret."\n"),
            'otpauth totp' => static fn (): Payload => Otpauth::totp($secret, 'jane@example.com', 'Acme & Co'),
            'otpauth totp sha256' => static fn (): Payload => Otpauth::totp(strtolower($secret), 'jane', 'Ácme', OtpAlgorithm::Sha256, 8, 60),
            'otpauth totp bad digits' => static fn (): Payload => Otpauth::totp($secret, 'jane', 'Acme', digits: 5),
            'otpauth totp no issuer' => static fn (): Payload => Otpauth::totp($secret, 'jane', ''),
            'otpauth totp no account' => static fn (): Payload => Otpauth::totp($secret, '', 'Acme'),
            'otpauth totp period' => static fn (): Payload => Otpauth::totp($secret, 'jane', 'Acme', period: 0),
            'otpauth hotp' => static fn (): Payload => Otpauth::hotp($secret, 'jane doe', 'Acme:Corp', 42, OtpAlgorithm::Sha512, 7),
            'otpauth hotp negative' => static fn (): Payload => Otpauth::hotp($secret, 'jane', 'Acme', -1),
        ];

        foreach ($payloads as $name => $make) {
            $cases[] = ['name' => $name] + self::describePayload($make);
        }

        $pending = [];

        foreach ([
            'epc locked level' => static fn () => Qr::epc(self::epcPayment())->errorCorrection('H')->info(),
            'epc same level' => static fn () => Qr::epc(self::epcPayment())->errorCorrection(ErrorCorrection::Medium)->info(),
            'epc max version' => static fn () => Qr::epc(self::epcPayment())->versions(1, 40)->info(),
            'epc boost' => static fn () => Qr::epc(self::epcPayment())->boostErrorCorrection()->info(),
            'bysquare eci' => static fn () => Qr::payBySquare(self::bySquareDocument())->eci(EciMode::Always)->info(),
            'bysquare level' => static fn () => Qr::payBySquare(self::bySquareDocument())->errorCorrection('q')->info(),
            'otpauth sensitivity' => static fn () => Qr::otpauth('otpauth://totp/A:b?secret='.$secret)->sensitivity(Sensitivity::Public)->info(),
            'text options' => static fn () => Qr::text('PRECEDENCE')->errorCorrection('low')->version(5)->mask(4)->boostErrorCorrection(false)->kanji()->eci(EciMode::Always)->segmentation(Segmentation::Single)->info(),
            'text versions' => static fn () => Qr::text('x')->versions(3, 2)->info(),
            'text mask' => static fn () => Qr::text('x')->mask(8)->info(),
            'text size' => static fn () => Qr::text('x')->size(8193)->info(),
            'text margin' => static fn () => Qr::text('x')->margin(65)->info(),
            'text radius' => static fn () => Qr::text('x')->moduleStyle(ModuleStyle::Rounded, 0.51)->info(),
            'text radius zero' => static fn () => Qr::text('x')->moduleStyle(ModuleStyle::Dots, 0.0)->info(),
            'text colour' => static fn () => Qr::text('x')->foreground('url(#x)')->info(),
            'text level' => static fn () => Qr::text('x')->errorCorrection('X')->info(),
            'vcard segmentation' => static fn () => Qr::vcard(new VCard('A'))->info(),
            'url fits' => static fn () => ['fits' => Qr::fits('https://example.com', ErrorCorrection::High, 1), 'fits2' => Qr::fits(str_repeat('9', 41), ErrorCorrection::Low, 1), 'fits3' => Qr::fits(str_repeat('9', 42), ErrorCorrection::Low, 1, Segmentation::Byte)],
        ] as $name => $run) {
            $pending[] = ['name' => $name] + self::attempt(static function () use ($run): array {
                $result = $run();

                return $result instanceof EncodingInfo ? self::info($result) : $result;
            });
        }

        return ['cases' => $cases, 'pending' => $pending];
    }

    /**
     * @param  Closure(): Payload  $make
     * @return array<string, mixed>
     */
    private static function describePayload(Closure $make): array
    {
        try {
            $payload = $make();
            $qr = $payload->toQrString();
        } catch (QrException $e) {
            return ['error' => self::error($e)];
        }

        $requirements = $payload->requirements();

        return [
            'qr' => bin2hex($qr),
            'sensitivity' => $payload->sensitivity()->value,
            'requirements' => self::requirements($requirements),
            'description' => $payload->description(app('translator')),
        ] + self::attempt(static fn (): array => self::info(Qr::make($payload)->info()));
    }

    /**
     * @return array<string, mixed>
     */
    private static function requirements(PayloadRequirements $requirements): array
    {
        return [
            'errorCorrection' => $requirements->errorCorrection?->value,
            'maxVersion' => $requirements->maxVersion,
            'segmentation' => $requirements->segmentation?->value,
            'eci' => $requirements->eci?->value,
            'boostErrorCorrection' => $requirements->boostErrorCorrection,
            'locked' => $requirements->locked,
        ];
    }

    // ── url + email corpus ──────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function urlEmail(): array
    {
        $urls = [
            'http://a', 'https://a.b', 'HTTPS://EXAMPLE.COM', 'http://a:80', 'http://a:0', 'http://a:65535', 'http://a:65536',
            'http://a:123456', 'http://a:', 'http://:80', 'http://@a', 'http://u@', 'http://u:p@a:1/x', 'http://a?x',
            'http://a#x', 'http://a/b:c', 'http://[::1]', 'http://[::1]:8080', 'http://[::1', 'http://a]', 'https://a\\b',
            'http:a', 'http:/a', 'http:80', 'http:123456', 'a:1', 'a:1/x', 'x:y', 'x-y+z.w://host', '1http://a', 'h_ttp://a',
            '://a', ':80', 'http://a b', "http://a\x7f", 'http://ä.de', 'http://a:+80', 'http://a:-1', 'http://a: 1',
            'http://a%20b', 'mailto:', 'mailto:x', 'file:///etc/passwd', 'file:///c:/x', 'http://a:8a', 'http://a:a8',
            'http://u:p@', 'http://a@b@c', 'http://a/@b', '//a', '/a', '?a', '#a', 'http://a:80:90', 'http://a:00080',
            'http://a:8080a', 'http://a?b@c', 'http://a#b@c', 'ftp://a:21', 'ws://a\\b', 'urn:isbn:0451450523', 'news:comp.lang',
        ];
        $schemes = ['http', 'https', 'ftp', 'mailto', 'file', 'ws', 'x', 'a', 'urn', 'news', 'x-y+z.w', 'h_ttp', 'tel'];
        $urlCases = [];

        foreach ($urls as $url) {
            $parts = @parse_url($url);
            $urlCases[] = [
                'url' => $url,
                'parse' => $parts === false ? null : ['scheme' => $parts['scheme'] ?? null],
            ] + self::attempt(static function () use ($url, $schemes): array {
                $payload = new Url($url, $schemes);

                return ['scheme' => $payload->scheme, 'host' => $payload->host];
            });
        }

        $emails = [
            'a@b.co', 'a@b', 'a.b@c.de', 'a..b@c.de', '.a@b.co', 'a.@b.co', '"a b"@c.de', '"a\\"b"@c.de', '"a"b"@c.de',
            'a@[127.0.0.1]', 'a@[256.0.0.1]', 'a@[IPv6:2001:db8::1]', 'a@[IPv6:2001:db8:0:0:0:0:0:1]', 'a@[IPv6:1:2:3:4:5:6:7:8:9]',
            'a@[IPv6:::ffff:1.2.3.4]', 'a@[IPv6:1:2:3:4:5::1.2.3.4]', 'a@[ipv6:::1]', 'jána@example.sk', 'a@exämple.sk',
            'a@xn--exmple-cua.sk', 'a@-b.co', 'a@b-.co', 'a@b--c.co', 'a@b.c-d', 'a@b.1co', 'a@b.xn--p1ai', 'A@B.CO',
            str_repeat('a', 64).'@b.co', str_repeat('a', 65).'@b.co', 'a@'.str_repeat('b', 63).'.co', 'a@'.str_repeat('b', 64).'.co',
            str_repeat('a', 60).'@'.str_repeat(str_repeat('b', 60).'.', 4).'co', 'a@'.str_repeat('b.', 125).'co',
            str_repeat('"a"', 30).'@b.co', 'a b@c.de', "a\n@b.co", "a@b.co\n", 'a@b.co ', ' a@b.co', 'a@@b.co', 'a@b..co',
            'a+tag@b.co', "o'neil@b.co", '!#$%&\'*+-/=?^_`{|}~@b.co', 'a@b_c.co', 'ж@б.рф', '漢字@例え.jp', 'a@b.co.',
            'x?bcc=evil&y=1@example.com', '"x,a@evil.com,"@example.com', '"\\\x01"@b.co', '""@b.co', '"""@b.co',
            str_repeat('a', 63).'"@b.co', str_repeat('a', 63).'""@b.co', '"'.str_repeat('a', 63).'"@b.co',
            str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 63).'.'.str_repeat('e', 57),
            str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 63).'.'.str_repeat('e', 58).'.f',
            'a\\b@c.de', '"a\\ž"@b.co', '"ž"@b.co', 'aže@b.co', '1@2.3', 'a@b.c0m', 'a@[1.2.3]', 'a@[01.2.3.4]',
            'a@[IPv6:a:b:c:d:e:f:a:b]', 'a@[IPv6:a::b::c]', 'a@[IPv6:1:2:3:4:5:6:7::]', 'a@[IPv6:1:2:3:4:5:6::1.2.3.4]',
        ];
        $emailCases = [];

        foreach ($emails as $email) {
            $emailCases[] = ['email' => $email, 'valid' => filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false];
        }

        return ['urls' => $urlCases, 'emails' => $emailCases];
    }

    // ── epc ─────────────────────────────────────────────────────────────────

    private static function epcPayment(): EpcPayment
    {
        return new EpcPayment('Franz Mustermänn', 'DE71110220330123456789', 'BHBLDEHHXXX', Money::ofMinor(1230, 'EUR'), 'GDDS', null, 'Rechnung 2026/42');
    }

    /**
     * @return array<string, mixed>
     */
    public static function epc(): array
    {
        $payments = [
            'reference text' => static fn (): EpcPayment => self::epcPayment(),
            'rf reference' => static fn (): EpcPayment => new EpcPayment('Jana Nováková', 'SK9611000000002918599669', null, Money::ofMinor(99, 'EUR'), null, 'rf18 5390 0754 7034'),
            'structured reference' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', reference: '  INV-2026/42 '),
            'creditor reference object' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', reference: CreditorReference::generate('539007547034')),
            'information only' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK96 1100 0000 0029 1859 9669', information: 'Thanks!'),
            'no amount' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', 'TATRSKBX'),
            'max amount' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', amount: Money::ofMinor('99999999999', 'EUR')),
            'too large amount' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', amount: Money::ofMinor('100000000000', 'EUR')),
            'zero amount' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', amount: Money::ofMinor(0, 'EUR')),
            'czk amount' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', amount: Money::ofMinor(100, 'CZK')),
            'whole amount' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', amount: Money::ofMinor(5000, 'EUR')),
            'normalised text' => static fn (): EpcPayment => new EpcPayment("  Jane\r\n\tDoe  ", 'SK9611000000002918599669', text: "Pay\nnow\u{0301}e"),
            'decomposed' => static fn (): EpcPayment => new EpcPayment("Na\u{0301}zov", 'SK9611000000002918599669'),
            'long name' => static fn (): EpcPayment => new EpcPayment(str_repeat('ž', 71), 'SK9611000000002918599669'),
            'max name' => static fn (): EpcPayment => new EpcPayment(str_repeat('ž', 70), 'SK9611000000002918599669', text: str_repeat('ť', 140), information: str_repeat('ľ', 70)),
            'long text' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', text: str_repeat('a', 141)),
            'long information' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', information: str_repeat('a', 71)),
            'long reference' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', reference: str_repeat('1', 36)),
            'bad rf' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', reference: 'RF00 1234'),
            'reference and text' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', reference: 'X1', text: 'y'),
            'empty name' => static fn (): EpcPayment => new EpcPayment(" \t ", 'SK9611000000002918599669'),
            'bad purpose' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', purpose: 'gdds'),
            'long purpose' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', purpose: 'ABCDE'),
            'bad iban' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599668'),
            'bad bic' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', 'TATRXXBX'),
            'blank bic' => static fn (): EpcPayment => new EpcPayment('Jana', 'SK9611000000002918599669', '  '),
            'non eea' => static fn (): EpcPayment => new EpcPayment('Jana', 'CH9300762011623852957'),
            'non eea bic' => static fn (): EpcPayment => new EpcPayment('Jana', 'CH9300762011623852957', 'UBSWCHZH80A'),
            'greek' => static fn (): EpcPayment => new EpcPayment('Ελένη Παπαδοπούλου', 'GR1601101250000000012300695'),
            'cyrillic' => static fn (): EpcPayment => new EpcPayment('Иван Петров', 'BG80BNBG96611020345678'),
            'payload too long' => static fn (): EpcPayment => new EpcPayment(str_repeat('ž', 70), 'SK9611000000002918599669', 'TATRSKBX', Money::ofMinor(1, 'EUR'), 'GDDS', null, str_repeat('ť', 140), str_repeat('ľ', 70)),
        ];

        $settings = [
            'default' => [null, null, null],
            '001' => [EpcVersion::V001, null, null],
            'iso-8859-1' => [EpcVersion::V002, EpcCharset::Iso88591, null],
            'iso-8859-2' => [null, EpcCharset::Iso88592, null],
            'iso-8859-5' => [null, EpcCharset::Iso88595, false],
            'iso-8859-7' => [null, EpcCharset::Iso88597, null],
            'iso-8859-15' => [null, EpcCharset::Iso885915, null],
            'strict' => [null, null, true],
        ];

        $cases = [];

        foreach ($payments as $name => $make) {
            foreach ($settings as $setting => [$version, $charset, $strict]) {
                $cases[] = ['name' => $name, 'setting' => $setting] + self::attempt(static function () use ($make, $version, $charset, $strict): array {
                    $payment = $make();
                    $payment = new EpcPayment($payment->name, $payment->iban, $payment->bic, $payment->amount, $payment->purpose, $payment->reference ?? $payment->structuredReference, $payment->text, $payment->information, $version, $charset, $strict);

                    return ['payload' => bin2hex($payment->toQrString())];
                });
            }
        }

        $parsed = [];
        $strings = [
            'v1' => (string) file_get_contents(__DIR__.'/../Fixtures/epc/v1-utf8.txt'),
            'v2 latin1' => (string) file_get_contents(__DIR__.'/../Fixtures/epc/v2-iso-8859-1.txt'),
            'crlf' => "BCD\r\n002\r\n1\r\nSCT\r\n\r\nJana\r\nSK9611000000002918599669\r\nEUR1.5",
            'trailing lf' => "BCD\n002\n1\nSCT\n\nJana\nSK9611000000002918599669\n",
            'twelve trailing lf' => "BCD\n002\n1\nSCT\nTATRSKBX\nJana\nSK9611000000002918599669\nEUR1\nGDDS\n\nText\nInfo\n",
            'latin2' => "BCD\n002\n3\nSCT\n\n".mb_convert_encoding('Žofia Šťastná', 'ISO-8859-2', 'UTF-8')."\nSK9611000000002918599669",
            'rf' => "BCD\n002\n1\nSCT\n\nJana\nSK9611000000002918599669\nEUR0.01\n\nRF18539007547034",
            'six lines' => "BCD\n002\n1\nSCT\n\nJana",
            'thirteen lines' => "BCD\n002\n1\nSCT\n\nJana\nSK9611000000002918599669\n\n\n\n\n\nx",
            'bad service' => "BCC\n002\n1\nSCT\n\nJana\nSK9611000000002918599669",
            'bad identification' => "BCD\n002\n1\nSCX\n\nJana\nSK9611000000002918599669",
            'bad version' => "BCD\n003\n1\nSCT\n\nJana\nSK9611000000002918599669",
            'bad charset' => "BCD\n002\n9\nSCT\n\nJana\nSK9611000000002918599669",
            'charset text' => "BCD\n002\n01\nSCT\n\nJana\nSK9611000000002918599669",
            'invalid utf8' => "BCD\n002\n1\nSCT\n\nJ\xe1na\nSK9611000000002918599669",
            'bad amount' => "BCD\n002\n1\nSCT\n\nJana\nSK9611000000002918599669\nEUR1.234",
            'amount comma' => "BCD\n002\n1\nSCT\n\nJana\nSK9611000000002918599669\nEUR1,50",
            'amount usd' => "BCD\n002\n1\nSCT\n\nJana\nSK9611000000002918599669\nUSD1",
            'amount huge' => "BCD\n002\n1\nSCT\n\nJana\nSK9611000000002918599669\nEUR1234567890",
            'amount zero' => "BCD\n002\n1\nSCT\n\nJana\nSK9611000000002918599669\nEUR0",
            'too long' => "BCD\n002\n1\nSCT\n\n".str_repeat('a', 340),
            'missing bic 001' => "BCD\n001\n1\nSCT\n\nJana\nSK9611000000002918599669",
        ];

        foreach ($strings as $name => $string) {
            $parsed[] = ['name' => $name, 'input' => bin2hex($string)] + self::attempt(static function () use ($string): array {
                $payment = EpcPayment::fromString($string);

                return [
                    'name' => $payment->name,
                    'iban' => $payment->iban->electronic(),
                    'bic' => $payment->bic?->value(),
                    'amount' => $payment->amount?->minor(),
                    'purpose' => $payment->purpose,
                    'reference' => $payment->structuredReference,
                    'creditorReference' => $payment->reference?->electronic(),
                    'text' => $payment->text,
                    'information' => $payment->information,
                    'version' => $payment->version?->value,
                    'charset' => $payment->charset?->value,
                    'roundTrip' => bin2hex($payment->toQrString()),
                ];
            });
        }

        return ['cases' => $cases, 'parsed' => $parsed];
    }

    // ── PAY by square ───────────────────────────────────────────────────────

    private static function bySquareDocument(): PayBySquare
    {
        return new PayBySquare([Payment::order(Money::ofMinor(12550, 'EUR'), [new BankAccount('SK9611000000002918599669', 'TATRSKBX')], new Beneficiary('Jana Nováková'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function bySquare(): array
    {
        $iban = 'SK9611000000002918599669';
        $documents = [
            'order' => static fn (): PayBySquare => new PayBySquare([Payment::order(
                amount: Money::ofMinor(12550, 'EUR'),
                accounts: [new BankAccount($iban, 'TATRSKBX')],
                beneficiary: new Beneficiary('Jana Nováková', 'Hlavná 1', 'Košice'),
                dueDate: CarbonImmutable::create(2026, 10, 15),
                variableSymbol: '20260042',
                constantSymbol: '0308',
                specificSymbol: '1',
                originatorsReference: 'REF/1',
                note: 'Faktúra 2026-0042 – ďakujeme ß 李明',
            )], 'qr-0001'),
            'no amount' => static fn (): PayBySquare => new PayBySquare([Payment::order(null, [new BankAccount($iban)], new Beneficiary('Útulok Labka'), currency: ' czk ')]),
            'standing order' => static fn (): PayBySquare => new PayBySquare([Payment::standingOrder(
                new StandingOrderDetails(Periodicity::Monthly, 15, [Month::January, Month::July, Month::December], CarbonImmutable::create(2027, 12, 31)),
                Money::ofMinor(3000, 'EUR'),
                [new BankAccount($iban), new BankAccount('CZ6508000000192000145399', 'GIBACZPX')],
                new Beneficiary('Mesto Košice', null, 'Košice'),
            )], 'qr-0002'),
            'weekly standing order' => static fn (): PayBySquare => new PayBySquare([Payment::standingOrder(new StandingOrderDetails(Periodicity::Weekly, 7), Money::ofMinor(1, 'EUR'), [new BankAccount($iban)], new Beneficiary('B'))]),
            'daily standing order' => static fn (): PayBySquare => new PayBySquare([Payment::standingOrder(new StandingOrderDetails(Periodicity::Daily), Money::ofMinor(1, 'EUR'), [new BankAccount($iban)], new Beneficiary('B'))]),
            'direct debit' => static fn (): PayBySquare => new PayBySquare([Payment::directDebit(
                new DirectDebitDetails(DirectDebitScheme::Sepa, DirectDebitType::Recurrent, '1', '2', 'orig', 'MANDATE-2026-7', 'SK12ZZZ70000000001', 'C-1', Money::ofMinor(5000, 'EUR'), CarbonImmutable::create(2028, 12, 31)),
                Money::ofMinor(1999, 'EUR'),
                [new BankAccount($iban, 'TATRSKBX')],
                new Beneficiary('Poisťovňa, a.s.'),
            )]),
            'direct debit bare' => static fn (): PayBySquare => new PayBySquare([Payment::directDebit(new DirectDebitDetails, null, [new BankAccount($iban)], new Beneficiary('B'), currency: 'EUR')]),
            'two payments' => static fn (): PayBySquare => new PayBySquare([
                Payment::order(Money::ofMinor(100, 'EUR'), [new BankAccount($iban)], new Beneficiary('First')),
                Payment::order(Money::ofMinor(250, 'CZK'), [new BankAccount('CZ6508000000192000145399')], new Beneficiary('Druhý')),
            ], 'INV-2'),
            'jpy' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1500, 'JPY'), [new BankAccount($iban)], new Beneficiary('Yen'))]),
            'beneficiary blank after deburr' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)], new Beneficiary('李明'))]),
            'note grows past 140' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)], new Beneficiary('B'), note: str_repeat('ß', 71))]),
            'no beneficiary' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)])]),
            'no payments' => static fn (): PayBySquare => new PayBySquare([]),
            'too many payments' => static fn (): PayBySquare => new PayBySquare(array_fill(0, 100, Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)]))),
            'long invoice id' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)])], '12345678901'),
            'no accounts' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [])]),
            'negative amount' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(-1, 'EUR'), [new BankAccount($iban)])]),
            'huge amount' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor('10000000000000000', 'EUR'), [new BankAccount($iban)])]),
            'mismatched currency' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)], currency: 'CZK')]),
            'no currency' => static fn (): PayBySquare => new PayBySquare([Payment::order(null, [new BankAccount($iban)])]),
            'bad currency' => static fn (): PayBySquare => new PayBySquare([Payment::order(null, [new BankAccount($iban)], currency: 'EURO')]),
            'unknown currency' => static fn (): PayBySquare => new PayBySquare([Payment::order(null, [new BankAccount($iban)], currency: 'XYZ')]),
            'bad symbol' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)], variableSymbol: '12345678901')]),
            'bad constant symbol' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)], constantSymbol: '12a')]),
            'long note' => static fn (): PayBySquare => new PayBySquare([Payment::order(Money::ofMinor(1, 'EUR'), [new BankAccount($iban)], note: str_repeat('n', 141))]),
            'standing order bad day' => static fn (): PayBySquare => new PayBySquare([Payment::standingOrder(new StandingOrderDetails(Periodicity::Weekly, 8), null, [new BankAccount($iban)], currency: 'EUR')]),
            'standing order daily day' => static fn (): PayBySquare => new PayBySquare([Payment::standingOrder(new StandingOrderDetails(Periodicity::Daily, 1), null, [new BankAccount($iban)], currency: 'EUR')]),
            'direct debit max amount currency' => static fn (): PayBySquare => new PayBySquare([Payment::directDebit(new DirectDebitDetails(maxAmount: Money::ofMinor(1, 'CZK')), Money::ofMinor(1, 'EUR'), [new BankAccount($iban)])]),
            'direct debit long mandate' => static fn (): PayBySquare => new PayBySquare([Payment::directDebit(new DirectDebitDetails(mandateId: str_repeat('m', 36)), null, [new BankAccount($iban)], currency: 'EUR')]),
        ];

        $settings = [
            'default' => [null, null],
            '1.0.0' => [BySquareVersion::V1_0_0, null],
            '1.1.0 no deburr' => [BySquareVersion::V1_1_0, false],
            '1.2.0 no deburr' => [BySquareVersion::V1_2_0, false],
        ];

        $cases = [];

        foreach ($documents as $name => $make) {
            foreach ($settings as $setting => [$version, $deburr]) {
                $cases[] = ['name' => $name, 'setting' => $setting] + self::attempt(static function () use ($make, $version, $deburr): array {
                    $document = $make();
                    $document = new PayBySquare($document->payments, $document->invoiceId, $version, $deburr);

                    return ['serialized' => $document->serialize(), 'code' => $document->encode()];
                });
            }
        }

        $decoded = [];
        $codes = [];

        foreach ((array) require __DIR__.'/../Fixtures/bysquare/wire-vectors.php' as $name => $vector) {
            $codes['wire '.$name] = $vector['code'];
        }

        $valid = self::bySquareDocument()->encode();
        $codes += [
            'own' => $valid,
            'lower case padded' => ' '.strtolower($valid).'== ',
            'not base32hex' => 'WXYZ',
            'empty' => '',
            'too long' => str_repeat('0', 4297),
            'short header' => '0000',
            'bad type' => Base32Hex::encode("\x10\x00\x10\x00".str_repeat("\x00", 10)),
            'bad version' => Base32Hex::encode("\x03\x00\x10\x00".str_repeat("\x00", 10)),
            'bad document type' => Base32Hex::encode("\x00\x10\x10\x00".str_repeat("\x00", 10)),
            'short length' => Base32Hex::encode("\x00\x00\x03\x00".str_repeat("\x00", 10)),
            'bad lzma' => Base32Hex::encode("\x00\x00\x10\x00\x01\x02\x03\x04\x05\x06"),
            'truncated' => substr($valid, 0, -8),
        ];

        foreach ([
            'bad crc' => "\x00\x00\x00\x00\t1\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'missing fields' => "\t1\t1\t1\tEUR",
            'extra fields' => "\t1\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t\textra",
            'bad payment type' => "\t1\t3\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'bad count' => "\t0",
            'newline count' => "\t1\n\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'bad date' => "\t1\t1\t1\tEUR\t20260230\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'good date' => "\t1\t1\t1\tEUR\t20240229\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'bad amount' => "\t1\t1\t1,5\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'long amount' => "\t1\t1\t1.123\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'bad iban' => "\t1\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599668\t\t0\t0\tB\t\t",
            'bad flag' => "\t1\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t2\t0\tB\t\t",
            'standing without ext' => "\t1\t2\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'standing ext' => "\t1\t2\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t1\t\t4095\tB\t20271231\t0\tB\t\t",
            'standing bad periodicity' => "\t1\t2\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t1\t\t\tx\t\t0\tB\t\t",
            'debit ext' => "\t1\t4\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t1\t1\t0\t1\t2\tref\tm\tc\tk\t5\t20281231\tB\t\t",
            'debit bad scheme' => "\t1\t4\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t1\t2\t\t\t\t\t\t\t\t\t\tB\t\t",
            'v1.0 without beneficiary' => "\t1\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0",
            'v1.0 blank beneficiary' => "\t1\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\t \t\t",
            'v1.0 named beneficiary' => "\t1\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tNamed\t\t",
            'currency only' => "\t1\t1\t\tCZK\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\t\t",
            'invalid utf8' => "\t1\t1\t1\tEUR\t\t\t\t\t\t\t1\tSK9611000000002918599669\t\t0\t0\tB\xff\t\t",
        ] as $name => $serialized) {
            $version = str_starts_with($name, 'v1.0') ? BySquareVersion::V1_0_0 : BySquareVersion::V1_2_0;
            $checked = $name === 'bad crc' ? $serialized : pack('V', crc32($serialized)).$serialized;
            $codes['frame '.$name] = Base32Hex::encode(chr($version->value)."\x00".pack('v', strlen($checked)).LzmaEncoder::encode($checked));
        }

        foreach ($codes as $name => $code) {
            $decoded[] = ['name' => $name, 'code' => $code] + self::attempt(static function () use ($code): array {
                $document = PayBySquare::decode($code);

                return ['version' => $document->version?->semver(), 'serialized' => $document->serialize()];
            });
        }

        return ['cases' => $cases, 'decoded' => $decoded];
    }

    // ── lzma ────────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function lzma(): array
    {
        $cases = [];

        foreach (Corpus::all() as $name => $input) {
            $cases[] = ['name' => $name, 'input' => bin2hex($input), 'encoded' => bin2hex(LzmaEncoder::encode($input))];
        }

        foreach (['pattern' => static fn (int $i): string => chr(($i * 7 + intdiv($i, 13)) & 0xFF), 'text' => static fn (int $i): string => 'abcde fghij'[$i % 11]] as $name => $byte) {
            $input = '';

            for ($i = 0; $i < 5000; $i++) {
                $input .= $byte($i);
            }

            $cases[] = ['name' => $name, 'input' => bin2hex($input), 'encoded' => bin2hex(LzmaEncoder::encode($input))];
        }

        return ['cases' => $cases];
    }

    // ── banking ─────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function banking(): array
    {
        $ibans = [
            'SK9611000000002918599669', 'sk96 1100 0000 0029 1859 9669', "SK96\u{00A0}1100-0000-0029-1859-9669", "SK96\u{2003}11000000002918599669",
            'SK9611000000002918599668', 'SK0011000000002918599669', 'SK0111000000002918599669', 'SK9911000000002918599669',
            'DE89370400440532013000', 'GB29NWBK60161331926819', 'GB29NWBK6016133192681', 'XX89370400440532013000',
            'CH9300762011623852957', 'NO9386011117947', 'MT84MALT011000012345MTLCAST001S', 'BR1800360305000010009795493C1',
            'LC55HEMM000100010012001200023015', 'RU0204452560040702810412345678901', 'FR1420041010050500013M02606',
            'IT60X0542811101000000123456', 'IT60x0542811101000000123456', 'SC18SSCB11010000000000001497USD', 'AD1200012030200359100100',
            'AX2112345600000785', 'FI2112345600000785', '', 'SK', 'SK96', 'SK96 1100 0000 0029 1859 966Ž', 'DE89 3704 0044 0532 0130 00 ',
            "DE89370400440532013000\n", 'NL91ABNA0417164300', 'NL91ABNA041716430A', 'XK051212012345678906',
        ];
        $ibanCases = [];

        foreach ($ibans as $value) {
            $ibanCases[] = ['input' => $value] + self::attempt(static function () use ($value): array {
                $iban = Iban::fromString($value);

                return ['electronic' => $iban->electronic(), 'formatted' => $iban->formatted(), 'country' => $iban->country(), 'checkDigits' => $iban->checkDigits(), 'bban' => $iban->bban(), 'eea' => $iban->isEea()];
            });
        }

        $bics = ['TATRSKBX', 'tatr sk bx', 'TATRSKBXXXX', 'TATRSKB', 'TATRXXBX', 'TATRSK10', 'TATRSKBX12', 'DEUTDEFF500', 'UBSWCHZH80A', '1ATRSKBX', 'TATRSKBX1A2', '', "TATR\tSKBX", 'TATRSKBXX'];
        $bicCases = [];

        foreach ($bics as $value) {
            $bicCases[] = ['input' => $value] + self::attempt(static function () use ($value): array {
                $bic = Bic::fromString($value);

                return ['value' => $bic->value(), 'institution' => $bic->institution(), 'country' => $bic->country(), 'location' => $bic->location(), 'branch' => $bic->branch(), 'test' => $bic->isTestCode()];
            });
        }

        $references = ['RF18539007547034', 'rf18 5390 0754 7034', 'RF18539007547035', 'RF00539007547034', 'RF01', 'RF', 'RF18', 'RF18'.str_repeat('1', 22), 'RF71A', 'RF7A', 'XX18539007547034', 'RF99ABCDEFGHIJKLMNOPQRSTU'];
        $referenceCases = [];

        foreach ($references as $value) {
            $referenceCases[] = ['input' => $value] + self::attempt(static fn (): array => ['electronic' => ($reference = CreditorReference::fromString($value))->electronic(), 'formatted' => $reference->formatted()]);
        }

        $generated = [];

        foreach (['539007547034', 'a1', '1', str_repeat('Z', 21), str_repeat('Z', 22), '', 'ab-c', ' 12 34 '] as $value) {
            $generated[] = ['input' => $value] + self::attempt(static fn (): array => ['electronic' => CreditorReference::generate($value)->electronic()]);
        }

        return ['ibans' => $ibanCases, 'bics' => $bicCases, 'references' => $referenceCases, 'generated' => $generated];
    }

    // ── colours ─────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function colors(): array
    {
        $inputs = [
            '#000', '#FFF', '#abcd', '#A1B2C3', '#a1b2c3d4', '#12345', '#1234567', '#ggg', '000000', ' #ABC ', "\t#abc\n",
            'red', 'RED', 'RebeccaPurple', 'notacolor', 'transparent', 'NONE', 'currentcolor', 'CurrentColor', 'inherit',
            'rgb(1,2,3)', 'RGB( 255 , 0 , 10 )', 'rgb(1.5,2%,3)', 'rgb(1000,2,3)', 'rgba(1,2,3,0.5)', 'rgba(1,2,3,.5)',
            'rgba(1,2,3,50%)', 'rgba(1,2,3)', 'rgb(1,2)', 'rgb(1 2 3)', 'rgb(-1,2,3)', 'url(#x)', 'var(--x)', 'expression(x)',
            '#abc"', 'red;', '', ' ', "rgb(1,\n2,3)", 'rgba(1,2,3,1.)', "rgb(1,2,3)\n", "#abc\n",
        ];
        $cases = [];

        foreach ($inputs as $input) {
            $cases[] = ['input' => $input, 'normalized' => Color::isValid($input) ? (new Color($input))->toSvg() : null];
        }

        return ['cases' => $cases];
    }

    // ── deburr ──────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function deburr(): array
    {
        $inputs = [
            'Príspevok na kávu', 'Ďakujeme ŽĽŤČŠ', 'ß straße', 'Æsir Øresund Åland', '李明 商店', '  spaces\t\ttabs\r\nnewlines  ',
            "Na\u{0301}zov", 'Ελένη', 'Иван Петров', '€ 100 – “quoted” — ‘single’', '🙂 emoji', 'Ŀ ŀ Ŋ ŋ', 'plain ascii',
            'Ỳ ỳ ǅ ǈ', "\u{00A0}nbsp\u{00A0}", '漢字テスト', 'Ⅻ ½ ²', '',
        ];
        $cases = [];

        foreach ($inputs as $input) {
            $cases[] = ['input' => $input, 'deburred' => Deburr::field($input)];
        }

        return ['cases' => $cases];
    }

    // ── errors ──────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public static function errors(): array
    {
        $exceptions = [
            'versionRange' => InvalidOptionException::versionRange(0, 41),
            'mask' => InvalidOptionException::mask(9),
            'size' => InvalidOptionException::size(0),
            'margin' => InvalidOptionException::margin(-1),
            'radius' => InvalidOptionException::radius(0.12345678),
            'radius zero' => InvalidOptionException::radius(0.0),
            'radius large' => InvalidOptionException::radius(1.5),
            'attribute' => InvalidOptionException::attribute(),
            'errorCorrection' => InvalidOptionException::errorCorrection(),
            'lockedByPayload' => InvalidOptionException::lockedByPayload('eci', 'PayBySquare'),
            'outOfBounds' => InvalidOptionException::outOfBounds(-1, 30, 21),
            'eci' => InvalidOptionException::eci(1000000),
            'renderAs' => InvalidOptionException::renderAs(),
            'color' => InvalidColorException::invalid('finderColor'),
            'required' => InvalidPayloadException::required('Wifi', 'ssid'),
            'tooLong' => InvalidPayloadException::tooLong('EPC', 'name', 70),
            'tooShort' => InvalidPayloadException::tooShort('Wifi', 'password', 8),
            'invalidFormat' => InvalidPayloadException::invalidFormat('Url', 'url'),
            'outOfRange' => InvalidPayloadException::outOfRange('Geo', 'latitude'),
            'unsupportedScheme' => InvalidPayloadException::unsupportedScheme('Url', 'url'),
            'mutuallyExclusive' => InvalidPayloadException::mutuallyExclusive('EPC', 'text', 'reference'),
            'unsupportedInVersion' => InvalidPayloadException::unsupportedInVersion('PAY by square', 'beneficiary', '1.0.0'),
            'unrepresentable' => InvalidPayloadException::unrepresentable('EPC', 'name', 'ISO-8859-1'),
            'ibanFormat' => InvalidIbanException::format(),
            'ibanCountry' => InvalidIbanException::country(),
            'ibanLength' => InvalidIbanException::length(),
            'ibanChecksum' => InvalidIbanException::checksum(),
            'bicFormat' => InvalidBicException::format(),
            'bicCountry' => InvalidBicException::country(),
            'rfFormat' => InvalidCreditorReferenceException::format(),
            'rfChecksum' => InvalidCreditorReferenceException::checksum(),
            'notEuro' => UnsupportedCurrencyException::notEuro('EPC'),
            'notIso' => UnsupportedCurrencyException::notIso('PAY by square', 'currency'),
            'mismatch' => UnsupportedCurrencyException::mismatch('PAY by square', 'directDebit.maxAmount'),
            'payloadTooLong' => PaymentPayloadTooLongException::bytes('EPC', 400, 331),
            'dataTooLong' => DataTooLongException::capacity(1000, 800, 1, 5, ErrorCorrection::Quartile),
            'inputTooLong' => DataTooLongException::input(8000, 7089),
            'unencodable' => UnencodableCharacterException::at(Mode::Alphanumeric, 3),
            'config' => InvalidQrConfigException::invalid('qr.svg.size', 'expected null or an integer between 1 and 8192'),
            'base32hex' => BySquareDecodeException::base32hex(),
            'header' => BySquareDecodeException::header(),
            'length' => BySquareDecodeException::length(),
            'crc' => BySquareDecodeException::crc(),
            'fields' => BySquareDecodeException::fields(),
            'value' => BySquareDecodeException::value('dueDate'),
            'lzma' => CorruptLzmaStreamException::because('the input ends before the data'),
            'decodeSize' => MatrixDecodeException::size(22),
            'decodeFormat' => MatrixDecodeException::format(),
            'decodeVersion' => MatrixDecodeException::version(),
            'decodeErrorCorrection' => MatrixDecodeException::errorCorrection(3),
            'decodeSegment' => MatrixDecodeException::segment('unknown mode indicator'),
        ];
        $cases = [];

        foreach ($exceptions as $name => $exception) {
            $cases[] = ['name' => $name] + self::error($exception) + [
                'en' => (string) __('qr::qr.errors.'.$exception->reason, ['field' => (string) $exception->field], 'en'),
                'sk' => (string) __('qr::qr.errors.'.$exception->reason, ['field' => (string) $exception->field], 'sk'),
            ];
        }

        return ['cases' => $cases];
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    /**
     * @param  Closure(): mixed  $run
     * @return array<string, mixed>
     */
    private static function attempt(Closure $run): array
    {
        try {
            return ['ok' => $run()];
        } catch (QrException $e) {
            return ['error' => self::error($e)];
        } catch (Throwable $e) {
            return ['error' => ['reason' => 'foreign', 'field' => null, 'message' => $e::class]];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function error(QrException $e): array
    {
        return [
            'reason' => $e->reason,
            'field' => $e->field,
            'message' => $e->getMessage(),
        ] + ($e instanceof InvalidPayloadException ? ['payloadType' => $e->payloadType] : []);
    }
}
