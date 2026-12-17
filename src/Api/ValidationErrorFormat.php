<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Corps d'une erreur 422, qui variait selon les contrôleurs Laravel. Une ressource le
 * choisit avec extraProperties: [ValidationErrorFormat::KEY => ...].
 */
final class ValidationErrorFormat
{
    public const string KEY = 'validation_error_format';

    /**
     * Réponse par défaut de Laravel : le premier message, puis « (and N more errors) ».
     */
    public const string SUMMARY = 'summary';

    /**
     * {"message": "The given data was invalid.", "errors": ...}
     */
    public const string GIVEN_DATA = 'given_data';

    /**
     * {"error": "Validation Error", "message": "The given data was invalid.", "errors": ...}
     */
    public const string GIVEN_DATA_WITH_ERROR = 'given_data_with_error';

    /**
     * @param array<string, list<string>> $errors
     *
     * @return array<string, mixed>
     */
    public static function body(string $format, array $errors): array
    {
        if (self::SUMMARY !== $format) {
            $body = ['message' => 'The given data was invalid.', 'errors' => $errors];

            return self::GIVEN_DATA_WITH_ERROR === $format ? ['error' => 'Validation Error'] + $body : $body;
        }

        $messages = array_merge(...array_values($errors));
        $message = (string) array_shift($messages);
        if ([] !== $messages) {
            $message .= \sprintf(' (and %d more %s)', \count($messages), 1 === \count($messages) ? 'error' : 'errors');
        }

        return ['message' => $message, 'errors' => $errors];
    }
}
