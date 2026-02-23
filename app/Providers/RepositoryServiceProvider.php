<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

// Interfaces
use App\Repositories\Interfaces\WarehouseRepositoryInterface;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use App\Repositories\Interfaces\StockRepositoryInterface;
use App\Repositories\Interfaces\ContactRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\PurchaseOrderRepositoryInterface;
use App\Repositories\Interfaces\JournalRepositoryInterface;

// Implementations
use App\Repositories\WarehouseRepository;
use App\Repositories\ProductRepository;
use App\Repositories\StockRepository;
use App\Repositories\ContactRepository;
use App\Repositories\InvoiceRepository;
use App\Repositories\PurchaseOrderRepository;
use App\Repositories\JournalRepository;

class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WarehouseRepositoryInterface::class,     WarehouseRepository::class);
        $this->app->bind(ProductRepositoryInterface::class,       ProductRepository::class);
        $this->app->bind(StockRepositoryInterface::class,         StockRepository::class);
        $this->app->bind(ContactRepositoryInterface::class,       ContactRepository::class);
        $this->app->bind(InvoiceRepositoryInterface::class,       InvoiceRepository::class);
        $this->app->bind(PurchaseOrderRepositoryInterface::class, PurchaseOrderRepository::class);
        $this->app->bind(JournalRepositoryInterface::class,       JournalRepository::class);
    }
}