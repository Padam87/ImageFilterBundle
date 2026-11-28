<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Controller;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\ImageFilter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A request lands here when the file is not there (the web server serves the generated ones): with a resolve key,
 * the file is generated and served.
 */
final class MediaController
{
    public function __construct(
        private ImageFilter $imageFilter,
        private ?string $placeholder = null,
    ) {
    }

    /**
     * @param string $path the requested file's path under the media directory
     */
    public function resolve(Request $request, string $path): Response
    {
        $token = $request->query->get('resolve');

        if (!is_string($token) || null === $resolved = $this->imageFilter->resolve($path, $token)) {
            throw new NotFoundHttpException();
        }

        [$path, $page, $preset] = $resolved;

        try {
            $generated = $this->imageFilter->apply($path, $page, $preset);
        } catch (ImageFilterException) {
            $generated = false;
        }

        if (!$generated) {
            return $this->placeholder();
        }

        $response = new BinaryFileResponse($this->imageFilter->getFilteredFile($path, $page, $preset));
        // the url changes with the source (t) and the preset's version
        $response->setPublic();
        $response->setMaxAge(31536000);
        $response->setImmutable();
        // nothing of the session is in it: the session listener would make it private and uncached when the app has
        // started one in the request (a firewall, a locale listener)
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    private function placeholder(): Response
    {
        if (null === $this->placeholder || !is_file($this->placeholder)) {
            throw new NotFoundHttpException();
        }

        $response = new BinaryFileResponse($this->placeholder);
        // not cached: the next upload or deploy may fix it
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
