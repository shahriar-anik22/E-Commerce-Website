# E-Commerce Website

A web-based shopping platform for product discovery, cart management, order processing, and inventory administration.

## Overview

The application provides a customer-facing shopping experience alongside administrative tools for managing products, categories, stock, and orders. It is built with a PHP backend and a MySQL database.

## Key Features

- Product browsing, search, and category filtering.
- Customer registration, login, and profile management.
- Shopping cart and checkout.
- Order placement and status tracking.
- Product and inventory management.
- Administrative management of products, categories, and orders.
- Order and sales summaries.

## Architecture

The application is organized into three logical layers:

- **Presentation:** HTML, CSS, and JavaScript interface.
- **Application:** PHP server-side logic, authentication, validation, and order processing.
- **Data:** MySQL storage for users, products, categories, and order records.

## Database Structure

| Table | Description |
|---|---|
| `users` | User accounts and information |
| `categories` | Product categories |
| `products` | Product details and stock quantity |
| `orders` | Customer order records |
| `order_items` | Products and quantities within each order |

## Technology Stack

- **Frontend:** HTML5, CSS3, JavaScript
- **Backend:** PHP
- **Database:** MySQL
- **Version Control:** Git and GitHub

## Run Locally

1. Install a local PHP environment such as XAMPP.
2. Clone or download this repository into the server's web directory (for example, `htdocs`).
3. Start Apache and MySQL.
4. Create the project database and import the supplied SQL file, if included.
5. Configure the database connection in the project configuration file.
6. Open the project through `http://localhost/E-Commerce-Website` (adjust the path to match your folder name).

## Project Objective

To provide a structured online shopping solution that simplifies purchasing while improving product, inventory, and order management.

## Future Scope

- Payment gateway integration.
- Product reviews and ratings.
- Wishlist and coupon functionality.
- Email or SMS order notifications.
- Sales analytics.

---

**Category:** Web Development  
**Project Type:** Full-Stack Web Application