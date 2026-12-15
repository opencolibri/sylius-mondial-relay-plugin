<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\ShippingExport;

use BitBag\SyliusShippingExportPlugin\Entity\ShippingExportInterface;
use Doctrine\Persistence\ObjectManager;
use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentClientInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Sylius\Bundle\ResourceBundle\Event\ResourceControllerEvent;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Exports the shipments of the "Mondial Relay" gateway of the BitBag shipping export plugin: registers each one
 * with Mondial Relay, saves its PDF label where BitBag serves the labels from, and sets the shipment number as the
 * tracking code of the Sylius shipment. Listens to "bitbag.shipping_export.export_shipment".
 */
final class ExportShipmentListener
{
    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ShipmentClientInterface $client,
        private readonly ShipmentRequestFactory $requestFactory,
        private readonly ObjectManager $shippingExportManager,
        private readonly Filesystem $filesystem,
        private readonly RequestStack $requestStack,
        private readonly string $shippingLabelsPath,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function __invoke(ResourceControllerEvent $event): void
    {
        $shippingExport = $event->getSubject();
        if (!$shippingExport instanceof ShippingExportInterface
            || MondialRelayShippingGatewayType::GATEWAY_CODE !== $shippingExport->getShippingGateway()?->getCode()) {
            return;
        }

        $shipment = $shippingExport->getShipment();
        if (null === $shipment) {
            return;
        }

        try {
            $request = $this->requestFactory->create($shipment, $shippingExport->getShippingGateway()->getConfig());
            $createdShipment = $this->client->createShipment($request);
            $label = $this->client->downloadLabel($createdShipment);
        } catch (MondialRelayException|\InvalidArgumentException $e) {
            $this->logger->error('The shipment could not be exported to Mondial Relay', [
                'order' => $shipment->getOrder()?->getNumber(),
                'exception' => $e,
            ]);
            $this->flash('error', 'bitbag.ui.shipping_export_error');
            // Mondial Relay explains what to fix in the language of the order (unknown relay point, invalid phone…).
            $this->flash('error', $e->getMessage());

            return;
        }

        $labelPath = $this->shippingLabelsPath . '/' . self::labelName($shippingExport, $createdShipment->number);
        $this->filesystem->dumpFile($labelPath, $label);

        $shippingExport->setLabelPath($labelPath);
        $shippingExport->setExternalId($createdShipment->number);
        $shippingExport->setState(ShippingExportInterface::STATE_EXPORTED);
        $shippingExport->setExportedAt(new \DateTime());

        if (null === $shipment->getTracking() || '' === $shipment->getTracking()) {
            $shipment->setTracking($createdShipment->number);
        }

        $this->shippingExportManager->persist($shippingExport);
        $this->shippingExportManager->flush();

        $this->flash('success', 'bitbag.ui.shipment_data_has_been_exported');
    }

    private static function labelName(ShippingExportInterface $shippingExport, string $shipmentNumber): string
    {
        $orderNumber = (string) $shippingExport->getShipment()?->getOrder()?->getNumber();

        return implode('_', array_filter([
            'mondial_relay',
            (string) preg_replace('~[^A-Za-z0-9]~', '', $orderNumber),
            (string) preg_replace('~[^0-9]~', '', $shipmentNumber),
        ], static fn (string $part): bool => '' !== $part)) . '.pdf';
    }

    private function flash(string $type, string $message): void
    {
        $session = $this->requestStack->getCurrentRequest()?->hasSession() ? $this->requestStack->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
