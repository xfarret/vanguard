<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Api\ApiProblem;
use App\Api\Input\DeviceLoginInput;
use App\Entity\PersonalAccessToken;
use App\Entity\User;
use App\Mail\EmailFactory;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Crée un jeton avec toutes les abilities (User::createMobileToken()) et prévient
 * l'utilisateur par mail. Écart voulu : 5 essais par minute pour une adresse et une IP,
 * comme le formulaire de connexion.
 *
 * @implements ProcessorInterface<DeviceLoginInput, JsonResponse>
 */
final readonly class DeviceTokenProcessor implements ProcessorInterface
{
    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public function __construct(
        private UserRepository $users,
        private UserPasswordHasherInterface $passwordHasher,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private ClockInterface $clock,
        #[Autowire(service: 'limiter.api_device_login')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $request = $context['request'] ?? null;
        \assert($request instanceof Request);
        $limit = $this->limiter->create(mb_strtolower((string) $data->email).'-'.$request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            throw ApiProblem::message(Response::HTTP_TOO_MANY_REQUESTS, 'Too Many Attempts.');
        }

        $user = $this->users->findOneBy(['email' => $data->email]);
        if (!$user instanceof User || !$this->passwordHasher->isPasswordValid($user, (string) $data->password)) {
            throw new ValidationException(new ConstraintViolationList([new ConstraintViolation('The provided credentials are incorrect.', null, [], $data, 'email', $data->email)]));
        }

        $secret = '';
        for ($i = 0; $i < 40; ++$i) {
            $secret .= self::ALPHABET[random_int(0, 61)];
        }
        // Même forme que les jetons de Sanctum : 40 caractères puis leur CRC32.
        $secret .= hash('crc32b', $secret);
        $token = new PersonalAccessToken()
            ->setTokenableType(User::MORPH_CLASS)
            ->setTokenableId((int) $user->getId())
            ->setName((string) $data->deviceName)
            ->setToken(hash('sha256', $secret))
            ->setAbilities('["*"]')
            ->setMobileAt($this->clock->now());
        $this->entityManager->persist($token);
        $this->entityManager->flush();

        $this->mailer->send(EmailFactory::deviceLogin($user));

        return new JsonResponse(['token' => $token->getId().'|'.$secret]);
    }
}
