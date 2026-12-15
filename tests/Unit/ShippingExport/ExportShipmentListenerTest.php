<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\ShippingExport;

use BitBag\SyliusShippingExportPlugin\Entity\ShippingExport;
use BitBag\SyliusShippingExportPlugin\Entity\ShippingExportInterface;
use BitBag\SyliusShippingExportPlugin\Entity\ShippingGateway;
use Doctrine\Persistence\ObjectManager;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\MockShipmentClient;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\ExportShipmentListener;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\ShipmentRequestFactory;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\ResourceBundle\Event\ResourceControllerEvent;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class ExportShipmentListenerTest extends TestCase
{
    use ShipmentFixtures;

    private string $labelsPath;

    private Session $session;

    protected function setUp(): void
    {
        $this->labelsPath = sys_get_temp_dir() . '/mondial-relay-labels-' . bin2hex(random_bytes(4));
        $this->session = new Session(new MockArraySessionStorage());
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->labelsPath);
    }

    public function testItExportsTheShipmentAndSavesItsLabel(): void
    {
        $shipment = self::shipment();
        $export = self::export('mondial_relay', $shipment);

        $manager = $this->createMock(ObjectManager::class);
        $manager->expects(self::once())->method('persist')->with($export);
        $manager->expects(self::once())->method('flush');

        $this->listener($manager)(new ResourceControllerEvent($export));

        self::assertSame(ShippingExportInterface::STATE_EXPORTED, $export->getState());
        self::assertNotNull($export->getExportedAt());
        $number = $export->getExternalId();
        self::assertNotNull($number);
        self::assertSame($number, $shipment->getTracking());

        $labelPath = $export->getLabelPath();
        self::assertSame($this->labelsPath . '/mondial_relay_000000042_' . $number . '.pdf', $labelPath);
        self::assertStringStartsWith('%PDF', (string) file_get_contents($labelPath));
        self::assertSame(['bitbag.ui.shipment_data_has_been_exported'], $this->session->getFlashBag()->get('success'));
    }

    public function testItKeepsTheTrackingCodeAlreadySet(): void
    {
        $shipment = self::shipment();
        $shipment->setTracking('MANUAL');

        $this->listener($this->createStub(ObjectManager::class))(new ResourceControllerEvent(self::export('mondial_relay', $shipment)));

        self::assertSame('MANUAL', $shipment->getTracking());
    }

    public function testItIgnoresTheOtherGateways(): void
    {
        $export = self::export('dpd', self::shipment());

        $manager = $this->createMock(ObjectManager::class);
        $manager->expects(self::never())->method('flush');

        $this->listener($manager)(new ResourceControllerEvent($export));

        self::assertSame(ShippingExportInterface::STATE_NEW, $export->getState());
    }

    public function testItReportsTheRefusalOfMondialRelay(): void
    {
        $shipment = self::shipment();
        $shipment->getOrder()?->getShippingAddress()?->setPostcode(MockShipmentClient::REFUSED_POSTAL_CODE);
        $export = self::export('mondial_relay', $shipment);

        $manager = $this->createMock(ObjectManager::class);
        $manager->expects(self::never())->method('flush');

        $this->listener($manager)(new ResourceControllerEvent($export));

        self::assertSame(ShippingExportInterface::STATE_NEW, $export->getState());
        self::assertNull($export->getLabelPath());
        $errors = $this->session->getFlashBag()->get('error');
        self::assertSame('bitbag.ui.shipping_export_error', $errors[0] ?? null);
        self::assertIsString($errors[1] ?? null);
        self::assertStringContainsString('10040', $errors[1]);
    }

    private function listener(ObjectManager $manager): ExportShipmentListener
    {
        $request = new Request();
        $request->setSession($this->session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new ExportShipmentListener(
            new MockShipmentClient(),
            new ShipmentRequestFactory(),
            $manager,
            new Filesystem(),
            $requestStack,
            $this->labelsPath,
        );
    }

    private static function export(string $gatewayCode, TestShipment $shipment): ShippingExport
    {
        $gateway = new ShippingGateway();
        $gateway->setCode($gatewayCode);
        $gateway->setConfig(self::CONFIG);

        $export = new ShippingExport();
        $export->setShippingGateway($gateway);
        $export->setShipment($shipment);

        return $export;
    }
}
