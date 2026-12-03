<?php

namespace ErnestDefoe\Armory\Controller;

use ErnestDefoe\Armory\BattlenetPassword;
use Flarum\Foundation\DispatchEventsTrait;
use Flarum\Foundation\ValidationException;
use Flarum\Http\AccessToken;
use Flarum\Http\RememberAccessToken;
use Flarum\Http\Rememberer;
use Flarum\Http\RequestUtil;
use Flarum\Http\SessionAccessToken;
use Flarum\Http\SessionAuthenticator;
use Flarum\Post\Exception\FloodingException;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\UserValidator;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * POST /api/armory/password: a member who signed up through Battle.net chooses
 * their first password.
 *
 * - Browser sessions only (so core's CSRF check has run); API keys and access
 *   tokens are refused, and it only ever touches the signed-in member.
 * - Only while the member is still on the "needs a password" list: once they
 *   have one, changing it goes through core (which asks for the current one).
 * - Core's password rules (UserValidator, including other extensions' rules)
 *   and core's hasher (User::changePassword).
 * - Five tries per member per 15 minutes.
 *
 * Core signs a member out everywhere when their password changes, so this
 * signs the current browser straight back in (keeping "remember me").
 */
class SetPasswordController implements RequestHandlerInterface
{
    use DispatchEventsTrait;

    private const MAX_TRIES = 5;

    public function __construct(
        protected BattlenetPassword $passwords,
        protected UserValidator $validator,
        protected SessionAuthenticator $authenticator,
        protected Rememberer $rememberer,
        protected Store $cache,
        protected Dispatcher $events,
        protected TranslatorInterface $translator,
        protected LoggerInterface $logger,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        // A browser session that passed core's CSRF check, never an API key or
        // an Authorization-header token (those skip CSRF).
        $session = $request->getAttribute('session');
        if (! $session instanceof Session || $request->getAttribute('bypassCsrfToken') || ! $this->passwords->pending($actor)) {
            throw new PermissionDeniedException();
        }

        $key = 'armory.password_tries.'.$actor->id;
        $tries = (int) $this->cache->get($key);
        if ($tries >= self::MAX_TRIES) {
            throw new FloodingException();
        }
        $this->cache->put($key, $tries + 1, 900);

        $body = (array) $request->getParsedBody();
        $password = Arr::get($body, 'password');
        $password = is_string($password) ? $password : '';

        $this->validator->assertValid(['password' => $password]);
        if (! hash_equals($password, (string) Arr::get($body, 'password_confirmation'))) {
            throw new ValidationException([
                'password_confirmation' => $this->translator->trans('ernestdefoe-armory.forum.set_password.mismatch'),
            ]);
        }

        $remember = AccessToken::findValid((string) $session->get('access_token')) instanceof RememberAccessToken;

        $actor->changePassword($password);
        $actor->save();
        $this->dispatchEventsFor($actor, $actor);

        // PasswordChanged just cleared every access token, this browser's too.
        $token = $remember ? RememberAccessToken::generate((int) $actor->id) : SessionAccessToken::generate((int) $actor->id);
        $this->authenticator->logIn($session, $token);

        $this->cache->forget($key);
        $this->logger->info('Armory: a Battle.net member set their password', ['user_id' => (int) $actor->id]);

        $response = new EmptyResponse(204);

        return $token instanceof RememberAccessToken ? $this->rememberer->remember($response, $token) : $response;
    }
}
