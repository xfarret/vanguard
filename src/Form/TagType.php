<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Tag;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire des tags (Livewire Tags\CreateForm et Tags\UpdateForm).
 *
 * @extends AbstractType<Tag>
 */
final class TagType extends AbstractType
{
    public const string HEX_COLOUR = '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, [
                'label' => 'Label',
                'empty_data' => '',
                'attr' => ['autofocus' => true],
                'constraints' => [new Assert\NotBlank(message: 'Please enter a label.')],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
            ])
            ->add('colour', ColorType::class, [
                'label' => 'Colour',
                'required' => false,
                'html5' => false,
                'help' => 'Optionally choose a colour to easily identify your tag.',
                'constraints' => [new Assert\Regex(pattern: self::HEX_COLOUR, message: 'The colour must be a valid hex color code (e.g., #d37445 or #f60).', normalizer: 'trim')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Tag::class]);
    }
}
