<?php

declare(strict_types=1);

namespace WcMs\Tests;

use WcMs\MoySklad\MoySkladGateway;
use WcMs\Services\CounterpartyResolver;
use WcMs\Support\PhoneNormalizer;

final class CounterpartyResolverTest extends TestCase
{
    public function testNormalizesRussianPhoneNumbers(): void
    {
        $this->assertSame('79991234567', PhoneNormalizer::normalize('+7 (999) 123-45-67'));
        $this->assertSame('79991234567', PhoneNormalizer::normalize('8 999 123 45 67'));
        $this->assertSame('74951234567', PhoneNormalizer::normalize('+7 495 123-45-67 доб. 22'));
    }

    public function testUsesExistingCounterpartyWhenPhoneMatches(): void
    {
        $gateway = new FakeMoySkladGateway([
            ['id' => 'agent-1', 'name' => 'Иван', 'phone' => '+7 999 123-45-67', 'meta' => ['href' => 'https://agent/1', 'type' => 'counterparty']],
        ]);
        $resolver = new CounterpartyResolver($gateway);

        $agent = $resolver->resolve([
            'billing' => ['first_name' => 'Ivan', 'last_name' => 'Petrov', 'phone' => '8 (999) 123-45-67', 'email' => 'ivan@example.ru'],
        ]);

        $this->assertSame('https://agent/1', $agent['meta']['href']);
        $this->assertSame(0, $gateway->createdCount);
    }

    public function testCreatesCounterpartyWhenPhoneIsNew(): void
    {
        $gateway = new FakeMoySkladGateway([]);
        $resolver = new CounterpartyResolver($gateway);

        $agent = $resolver->resolve([
            'billing' => ['first_name' => 'Olga', 'last_name' => 'Sokolova', 'phone' => '+7 900 111-22-33', 'email' => 'olga@example.ru'],
        ]);

        $this->assertSame('https://agent/new-1', $agent['meta']['href']);
        $this->assertSame(1, $gateway->createdCount);
        $this->assertSame('79001112233', PhoneNormalizer::normalize($gateway->createdPayloads[0]['phone']));
        $this->assertSame('olga@example.ru', $gateway->createdPayloads[0]['email']);
    }
}

final class FakeMoySkladGateway implements MoySkladGateway
{
    public int $createdCount = 0;

    /** @var list<array<string, mixed>> */
    public array $createdPayloads = [];

    /** @param list<array<string, mixed>> $counterparties */
    public function __construct(private array $counterparties)
    {
    }

    public function findCounterpartiesByPhone(string $phone): array
    {
        return $this->counterparties;
    }

    public function createCounterparty(array $payload): array
    {
        $this->createdCount++;
        $this->createdPayloads[] = $payload;

        return ['id' => 'new-1', 'name' => $payload['name'], 'phone' => $payload['phone'], 'meta' => ['href' => 'https://agent/new-1', 'type' => 'counterparty']];
    }

    public function createCustomerOrder(array $payload): array
    {
        return ['id' => 'order-new', 'meta' => ['href' => 'https://order/new']];
    }

    public function updateCustomerOrder(string $href, array $payload): array
    {
        return ['id' => 'order-updated', 'meta' => ['href' => $href]];
    }
}
