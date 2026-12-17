<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<BackupDestinationData>
 */
final class BackupDestinationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, ['label' => 'Label', 'empty_data' => '', 'attr' => ['autofocus' => true]])
            ->add('type', ChoiceType::class, [
                'label' => 'Type',
                'choices' => BackupDestinationData::TYPES,
                'invalid_message' => 'Please select a valid type.',
            ])
            ->add('s3AccessKey', TextType::class, ['label' => 'Access Key', 'required' => false])
            ->add('s3SecretKey', TextType::class, ['label' => 'Secret Key', 'required' => false])
            ->add('s3BucketName', TextType::class, ['label' => 'Bucket Name', 'required' => false])
            ->add('customS3Region', TextType::class, [
                'label' => 'Region',
                'required' => false,
                'help' => 'The region where the bucket is located. This is optional for Custom S3s.',
            ])
            ->add('customS3Endpoint', TextType::class, ['label' => 'Endpoint', 'required' => false])
            ->add('usePathStyleEndpoint', CheckboxType::class, [
                'label' => 'Use Path Style Endpoint',
                'required' => false,
                'block_prefix' => 'toggle',
                'help' => 'This will append the bucket name to the URL instead of adding it as a subdomain.',
            ])
            ->add('sftpHost', TextType::class, ['label' => 'Host', 'required' => false])
            ->add('sftpPort', IntegerType::class, [
                'label' => 'SSH Port',
                'required' => false,
                'invalid_message' => 'The SSH port must be a number between 1 and 65535.',
            ])
            ->add('sftpUsername', TextType::class, ['label' => 'SSH Username', 'required' => false])
            ->add('sftpPath', TextType::class, [
                'label' => 'Base Directory',
                'required' => false,
                'attr' => ['placeholder' => '/var/backups/vanguard'],
                'help' => 'An absolute path. The directory of a backup task is created inside it.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => BackupDestinationData::class]);
    }
}
