<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="./templates/standard/static/main.min.css">
    <title>404 - Page Not Found</title>
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: white;
            color: #333;
        }

        .not-found-container {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .not-found {
            display: flex;
            flex-direction: column-reverse; /* Changed to column-reverse for mobile */
            align-items: center;
            justify-content: center;
            width: 100%;
            max-width: 1240px;
            background: white;
            padding: 40px;
            box-sizing: border-box;
        }

        .not-found__content {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 20px;
            width: 100%;
        }

        .not-found__img-container {
            margin-bottom: 30px; /* Changed from margin-top to margin-bottom */
            max-width: 500px;
            width: 100%;
        }

        .not-found h3 {
            font-size: 160px;
            margin: 0;
            line-height: 1;
            color: var(--color-primary);
            font-weight: 700;
        }

        .not-found h5 {
            margin: 0 0 10px 0;
            color: var(--color-primary);
            font-size: 2rem;
            font-weight: 600;
        }

        .not-found p {
            margin: 0;
            font-size: 1.1rem;
            line-height: 1.6;
            color: #666;
            max-width: 600px;
        }

        .not-found a {
            margin-top: 10px;
            padding: 12px 24px;
            text-decoration: none;
        }

        .not-found img {
            width: 100%;
            height: auto;
            object-fit: contain;
        }

        @media (min-width: 992px) {
            .not-found {
                flex-direction: row;
                gap: 60px;
                padding: 60px;
            }

            .not-found__content {
                width: 50%;
                align-items: flex-start;
                text-align: left;
            }

            .not-found__img-container {
                width: 50%;
                margin-bottom: 0; /* Reset margin for desktop */
            }
        }

        @media (max-width: 480px) {
            .not-found h3 {
                font-size: 120px;
            }

            .not-found h5 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
<div class="not-found-container">
    <div class="not-found">
        <div class="not-found__content">
            <h3>404</h3>
            <h5>SORRY! PAGE NOT FOUND</h5>
            <p>Ooops! It looks like you've taken a wrong turn. Don't worry, let's get you back on track. Click the 'Back' button to return to where you were. If you continue to experience issues, please contact our support team for assistance. Thank you for your patience!</p>
            <a href="/" class="forma-button auth-page__btn">&larr; Back to Home</a>
        </div>
        <div class="not-found__img-container">
            <img src="<?php echo Layout::path() . 'images/404.png'; ?>" alt="404 error illustration">
        </div>
    </div>
</div>
</body>
</html>