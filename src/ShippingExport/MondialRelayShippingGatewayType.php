<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\ShippingExport;

use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentRequest;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

/**
 * The settings of the "Mondial Relay" shipping gateway of the BitBag shipping export plugin: the sender printed on
 * the labels and how to weigh the parcels. The API credentials stay in the bundle configuration (environment
 * variables), never in the database.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class MondialRelayShippingGatewayType extends AbstractType
{
    public const GATEWAY_CODE = 'mondial_relay';

    /** The validation group of the BitBag gateway form. */
    private const GROUPS = ['bitbag'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('sender_company', TextType::class, [
                'label' => 'opencolibri_mondial_relay.ui.sender_company',
                'constraints' => self::required(30),
            ])
            ->add('sender_street', TextType::class, [
                'label' => 'opencolibri_mondial_relay.ui.sender_street',
                'constraints' => self::required(40),
            ])
            ->add('sender_additional_address', TextType::class, [
                'label' => 'opencolibri_mondial_relay.ui.sender_additional_address',
                'required' => false,
                'constraints' => [new Length(max: 30, groups: self::GROUPS)],
            ])
            ->add('sender_postal_code', TextType::class, [
                'label' => 'opencolibri_mondial_relay.ui.sender_postal_code',
                'constraints' => self::required(10),
            ])
            ->add('sender_city', TextType::class, [
                'label' => 'opencolibri_mondial_relay.ui.sender_city',
                'constraints' => self::required(30),
            ])
            ->add('sender_country', CountryType::class, [
                'label' => 'opencolibri_mondial_relay.ui.sender_country',
                'preferred_choices' => ['FR', 'BE', 'LU', 'ES', 'PT', 'NL', 'DE', 'IT', 'AT'],
                'constraints' => [new NotBlank(groups: self::GROUPS)],
            ])
            ->add('sender_phone', TextType::class, [
                'label' => 'opencolibri_mondial_relay.ui.sender_phone',
                'constraints' => self::required(20),
            ])
            ->add('sender_email', EmailType::class, [
                'label' => 'opencolibri_mondial_relay.ui.sender_email',
                'required' => false,
                'constraints' => [new Email(groups: self::GROUPS), new Length(max: 70, groups: self::GROUPS)],
            ])
            ->add('label_format', ChoiceType::class, [
                'label' => 'opencolibri_mondial_relay.ui.label_format',
                'choices' => array_combine(ShipmentRequest::LABEL_FORMATS, ShipmentRequest::LABEL_FORMATS),
                'empty_data' => '10x15',
            ])
            ->add('weight_unit', ChoiceType::class, [
                'label' => 'opencolibri_mondial_relay.ui.weight_unit',
                'help' => 'opencolibri_mondial_relay.ui.weight_unit_help',
                'choices' => [
                    'opencolibri_mondial_relay.ui.kilograms' => ShipmentRequestFactory::KILOGRAMS,
                    'opencolibri_mondial_relay.ui.grams' => ShipmentRequestFactory::GRAMS,
                ],
                'empty_data' => ShipmentRequestFactory::KILOGRAMS,
            ])
            ->add('default_weight', IntegerType::class, [
                'label' => 'opencolibri_mondial_relay.ui.default_weight',
                'help' => 'opencolibri_mondial_relay.ui.default_weight_help',
                'empty_data' => '1000',
                'constraints' => [new NotBlank(groups: self::GROUPS), new Range(min: 10, max: 150_000, groups: self::GROUPS)],
            ])
        ;
    }

    /**
     * @param positive-int $max
     *
     * @return list<Constraint>
     */
    private static function required(int $max): array
    {
        return [new NotBlank(groups: self::GROUPS), new Length(max: $max, groups: self::GROUPS)];
    }
}
