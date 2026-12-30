<?php

namespace Webkul\Admin\Exceptions;

use App\Exceptions\Handler as AppExceptionHandler;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends AppExceptionHandler
{
    /**
     * Json error messages.
     *
     * @var array
     */
    protected $jsonErrorMessages = [];

    /**
     * Create handler instance.
     *
     * @return void
     */
    public function __construct(Container $container)
    {
        parent::__construct($container);

        $this->jsonErrorMessages = [
            '404' => trans('admin::app.common.resource-not-found'),
            '403' => trans('admin::app.common.forbidden-error'),
            '401' => trans('admin::app.common.unauthenticated'),
            '500' => trans('admin::app.common.internal-server-error'),
        ];
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  Request  $request
     * @return Response
     */
    public function render($request, Throwable $exception)
    {
        // Skip logging for routine HTTP 404s (favicon, missing assets, etc.)
        if ($exception instanceof HttpException && $exception->getStatusCode() === 404) {
            return $this->renderCustomResponse($exception);
        }

        // A missing/deleted record (stale link, direct URL guess) is a routine 404, not an application error
        if ($exception instanceof ModelNotFoundException) {
            Log::warning('Admin: model not found', [
                'model'   => $exception->getModel(),
                'ids'     => $exception->getIds(),
                'url'     => $request->fullUrl(),
                'user_id' => auth()->guard('user')->id(),
            ]);

            return $this->renderCustomResponse($exception);
        }

        // No Log::error here: report() already sends the exception to Sentry (grouped per exception)
        // and logs its context (bootstrap/app.php). A fixed-message log on top lumped every admin
        // error into one Bugsink issue ("Admin exception occurred", PRIVATESCAN_CRM_PROD-3).
        if (! config('app.debug')) {
            return $this->renderCustomResponse($exception) ?? $this->renderWithoutServerErrorDetails($request, $exception);
        }

        return parent::render($request, $exception);
    }

    /**
     * Without debug, every exception the admin does not map itself gets Laravel's own rendering, so a client error keeps
     * its status, body and headers (429 with Retry-After, 405, 419, 422 from a renderable, 401 from an AuthenticationException,
     * an exception with its own render()). Only a server error becomes the generic 500 without details.
     *
     * @param  Request  $request
     * @return \Symfony\Component\HttpFoundation\Response
     */
    private function renderWithoutServerErrorDetails($request, Throwable $exception)
    {
        $response = parent::render($request, $exception);

        if ($response->getStatusCode() >= 500 && $response->getStatusCode() !== 503) {
            // Already reported (Sentry + log) by report(); see render().
            return $this->response(500);
        }

        return $response;
    }

    /**
     * Convert an authentication exception into a response.
     *
     * @param  Request  $request
     * @return Response
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->jsonErrorMessages[401]], 401);
        }

        return redirect()->guest(route('customer.session.index'));
    }

    /**
     * Render custom HTTP response: the admin's own translated message (JSON) or error page for 401, 403, 404, 503 and
     * every 5xx HttpException. Null for everything else, which keeps Laravel's rendering (see render()).
     *
     * @return Response|null
     */
    private function renderCustomResponse(Throwable $exception)
    {
        if ($exception instanceof AuthorizationException) {
            return $this->response(403);
        }

        if ($exception instanceof HttpException) {
            $statusCode = $exception->getStatusCode();

            if (in_array($statusCode, [401, 403, 404, 503])) {
                return $this->response($statusCode);
            }

            return $statusCode >= 500 ? $this->response(500) : null;
        }

        if ($exception instanceof ModelNotFoundException) {
            // Already logged as a warning in render() above.
            return $this->response(404);
        }

        return null;
    }

    /**
     * Return custom response.
     *
     * @param  string  $path
     * @param  string  $errorCode
     * @return mixed
     */
    private function response($errorCode)
    {
        $errorCode = (int) $errorCode;

        if (request()->expectsJson()) {
            return response()->json([
                'message' => isset($this->jsonErrorMessages[$errorCode])
                    ? $this->jsonErrorMessages[$errorCode]
                    : trans('admin::app.common.something-went-wrong'),
            ], $errorCode);
        }

        return response()->view('admin::errors.index', ['errorCode' => $errorCode], $errorCode);
    }
}
