<?php

namespace Tests\Unit;

use App\Services\BookServices;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BookServicesTest extends TestCase
{
    #[Test]
    public function it_extracts_the_isbn_from_the_vision_text_detection_response()
    {
        Http::fake([
            'vision.googleapis.com/*' => Http::response([
                'responses' => [[
                    'textAnnotations' => [
                        ['description' => "Some Book Title\nISBN 978-3-16-148410-0"],
                        ['description' => 'ISBN'],
                        ['description' => '978-3-16-148410-0'],
                    ],
                ]],
            ], 200),
        ]);

        $file = UploadedFile::fake()->image('book-cover.jpg');

        $isbn = BookServices::getISBN($file);

        $this->assertSame('9783161484100', $isbn);
    }

    #[Test]
    public function it_posts_a_text_detection_request_to_the_google_vision_rest_endpoint()
    {
        Http::fake([
            'vision.googleapis.com/*' => Http::response(['responses' => [[]]], 200),
        ]);

        $file = UploadedFile::fake()->image('book-cover.jpg');

        BookServices::getISBN($file);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'vision.googleapis.com/v1/images:annotate')
                && ($request['requests'][0]['features'][0]['type'] ?? null) === 'TEXT_DETECTION';
        });
    }

    #[Test]
    public function it_sends_the_api_key_in_a_header_and_keeps_it_out_of_the_url()
    {
        config(['constants.google.vision-api-key' => 'test-vision-key']);
        Http::fake([
            'vision.googleapis.com/*' => Http::response(['responses' => [[]]], 200),
        ]);

        BookServices::getISBN(UploadedFile::fake()->image('book-cover.jpg'));

        Http::assertSent(function ($request) {
            return $request->hasHeader('X-Goog-Api-Key', 'test-vision-key')
                && ! str_contains($request->url(), 'test-vision-key');
        });
    }

    #[Test]
    public function it_returns_an_empty_isbn_when_google_vision_does_not_answer_in_time()
    {
        Http::fake([
            'vision.googleapis.com/*' => Http::failedConnection('cURL error 28: Operation timed out'),
        ]);

        $isbn = BookServices::getISBN(UploadedFile::fake()->image('book-cover.jpg'));

        $this->assertSame('', $isbn);
    }

    #[Test]
    public function it_gives_google_vision_enough_time_to_read_a_large_photo()
    {
        $timeout = null;
        Http::fake(function ($request, array $options) use (&$timeout) {
            $timeout = $options['timeout'];

            return Http::response(['responses' => [[]]], 200);
        });

        BookServices::getISBN(UploadedFile::fake()->image('book-cover.jpg'));

        $this->assertGreaterThanOrEqual(30, $timeout);
    }
}
