<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="./templates/standard/static/main.min.css">
    <title>404 - Page Not Found</title>

    <style>
        .not-found {
            display: flex;
            align-items: center;
            overflow: auto;
        }

        .not-found__img-container {
            display: none;
        }

        .not-found__content {
            padding: 0 10px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 15px;
            text-align: center;
        }

        @media (min-width: 768px) {
            .not-found {
                max-width: 1240px;
                margin: 0 auto;
                padding: 40px;
                flex-direction: row;
                justify-content: start;
            }

            .not-found__content {
                width: 40%;
                align-items: start;
                text-align: left;
            }

            .not-found__img-container {
                width: 60%;
                display: flex;
                justify-content: center;
                align-items: center;
                object-fit: contain;
            }

            .not-found img {
                width: 100%;
                height: 100%;
            }
        }
    </style>
</head>

<body>
    <div class="not-found">
        <div class="not-found__content">
            <h3 style="font-size: 160px;">404</h3>
            <h5 style="margin-bottom: 5px; color: var(--color-primary); font-size: 2rem;">SORRY! PAGE NOT FOUND</h5>
            <p>Ooops! It looks like you've taken a wrong turn. Don't worry, let's get you back on track. Click the 'Back' button to return to where you were. If you continue to experience issues, please contact our support team for assistance. Thank you for your patience!</p>
            <a href="/" class="forma-button auth-page__btn">&larr; Back to Home</a>
        </div>

        <div class="not-found__img-container">
            <img src="<?php echo Layout::path() . 'images/404.png'; ?>" alt="tangerine 404">
        </div>
    </div>
</body>

</html>
