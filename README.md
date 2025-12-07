# Laravel Multi-Vendor Order Processing

A robust e-commerce backend implementation featuring a multi-vendor architecture, dynamic pricing engine, and asynchronous processing.

## Features

- **Multi-Vendor Support**: Automatically selects the vendor with the lowest price for each product in the cart.
- **Dynamic Pricing Engine**: Implements the Strategy Pattern to apply flexible discount rules (Category, Loyalty, Quantity-based).
- **Order Splitting**: Automatically splits a customer's cart into sub-orders grouped by vendor using bulk operations.
- **Asynchronous Notifications**: Dispatches queued jobs to notify vendors using Redis.
- **REST API**: Clean JSON API for checkout and product browsing with caching.
- **Dockerized**: Fully containerized environment (Nginx, PHP 8.2, MySQL 8, Redis).

## Tech Stack

- **Framework**: Laravel 12
- **Database**: MySQL 8.0
- **Cache/Queue**: Redis (with caching for price optimization)
- **Server**: Nginx
- **Containerization**: Docker & Docker Compose

## Setup & Installation

1. **Start the containers**
   ```bash
   docker-compose up -d
   ```

2. **Install Dependencies**
   ```bash
   docker-compose exec app composer install
   ```

3. **Setup Database**
   Run migrations and seed the database with test data (Categories, Vendors, Products):
   ```bash
   docker-compose exec app php artisan migrate --seed
   ```

4. **Start Queue Worker**
   To process vendor notifications:
   ```bash
   docker-compose exec app php artisan queue:work
   ```

## API Usage

### Checkout Endpoint

**POST** `/api/checkout`

**Payload:**
```json
{
    "customer_email": "customer@example.com",
    "items": [
        {
            "product_id": 1,
            "quantity": 1
        },
        {
            "product_id": 2,
            "quantity": 2
        }
    ]
}
```

**Response (Success 201):**
```json
{
    "message": "Order placed successfully",
    "data": {
        "order_id": 15,
        "total_amount": 125.50,
        "status": "completed",
        "sub_orders": [
            {
                "id": 21,
                "vendor": "TechStore A",
                "amount": 90.00,
                "status": "pending"
            },
            {
                "id": 22,
                "vendor": "BookStore B",
                "amount": 35.50,
                "status": "pending"
            }
        ]
    }
}
```

### Products API

**GET** `/api/products/best-prices` - List products with best prices
**GET** `/api/products/{id}` - Get product details with all vendor options

**Query Parameters:**
- `category_id` - Filter by category
- `max_price` - Filter by maximum price

## Testing

Run the full test suite (19 tests, 69 assertions):

```bash
docker-compose exec app php artisan test
```
