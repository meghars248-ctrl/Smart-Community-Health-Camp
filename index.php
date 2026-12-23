
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Smart Community Health Camp</title>

    <link rel="stylesheet" href="style.css">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f0f7ff;
            color: #183153;
        }

        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            padding: 18px 5%;
            background: #075bb5;
            color: white;
        }

        header h2 {
            margin: 0;
            font-size: 21px;
        }

        nav {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
        }

        nav a {
            color: white;
            text-decoration: none;
            font-weight: bold;
        }

        nav a:hover {
            text-decoration: underline;
        }

        .hero {
            min-height: 430px;
            padding: 90px 20px;
            text-align: center;
            background: linear-gradient(120deg, #dceeff, #e1f8f4);
        }

        .hero h1 {
            max-width: 800px;
            margin: 0 auto 18px;
            color: #075bb5;
            font-size: clamp(30px, 5vw, 48px);
        }

        .hero p {
            max-width: 650px;
            margin: 0 auto 28px;
            color: #52657c;
            font-size: 17px;
            line-height: 1.7;
        }

        .button {
            display: inline-block;
            margin: 7px;
            padding: 14px 23px;
            background: #0878e8;
            color: white;
            text-decoration: none;
            font-weight: bold;
            border-radius: 9px;
            transition: .2s;
        }

        .button:hover {
            background: #075bb5;
            transform: translateY(-2px);
        }

        .button.secondary {
            background: white;
            color: #075bb5;
            border: 2px solid #0878e8;
        }

        .button.secondary:hover {
            background: #e8f3ff;
        }

        .features-section {
            max-width: 1200px;
            margin: 55px auto;
            padding: 0 20px;
        }

        .features-heading {
            margin-bottom: 30px;
            text-align: center;
        }

        .features-heading h2 {
            color: #075bb5;
            font-size: 30px;
        }

        .features {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 22px;
        }

        .card {
            padding: 28px 20px;
            background: white;
            border: 1px solid #dce8f5;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 5px 18px rgba(24, 70, 120, .07);
        }

        .card .icon {
            font-size: 35px;
            margin-bottom: 12px;
        }

        .card h3 {
            color: #075bb5;
        }

        .card p {
            color: #64748b;
            line-height: 1.6;
        }

        .cta {
            margin: 45px 20px;
            padding: 35px 20px;
            background: white;
            border: 1px solid #dce8f5;
            border-radius: 15px;
            text-align: center;
        }

        .cta h2 {
            color: #075bb5;
        }

        footer {
            margin-top: 40px;
            padding: 22px;
            background: #075bb5;
            color: white;
            text-align: center;
        }

        @media(max-width: 950px) {

            .features {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

        }

        @media(max-width: 600px) {

            header {
                flex-direction: column;
                align-items: flex-start;
            }

            nav {
                gap: 12px;
            }

            .hero {
                padding: 65px 18px;
            }

            .features {
                grid-template-columns: 1fr;
            }

            .button {
                width: 100%;
                max-width: 280px;
            }

        }

    </style>

</head>

<body>

<header>

    <h2>♥ Smart Community Health Camp</h2>

    <nav>

        <a href="index.php">Home</a>

        <a href="camp-details.php">Camp Details</a>

        <a href="register.php">Register</a>

        <a href="login.php">Login</a>

        <a href="queue-status.php">Queue Status</a>

    </nav>

</header>

<main>

    <section class="hero">

        <h1>Better Health for a Stronger Community</h1>

        <p>
            Register for community health camps, receive your
            token, and track your patient queue easily.
            Our digital system makes health camp management
            simpler and more efficient.
        </p>

        <a class="button" href="camp-details.php">
            View Health Camps
        </a>

        <a class="button secondary" href="register.php">
            Register Now
        </a>

    </section>

    <section class="features-section">

        <div class="features-heading">

            <h2>Our Main Features</h2>

            <p>
                Digital solutions for better health camp management.
            </p>

        </div>

        <div class="features">

            <div class="card">

                <div class="icon"></div>

                <h3>Easy Registration</h3>

                <p>
                    Register online or at the health camp counter
                    with a simple registration process.
                </p>

            </div>

            <div class="card">

                <div class="icon"></div>

                <h3>Token System</h3>

                <p>
                    Receive a unique camp-specific token
                    and join the patient queue.
                </p>

            </div>

            <div class="card">

                <div class="icon"></div>

                <h3>Queue Tracking</h3>

                <p>
                    Check whether your registration is waiting,
                    in consultation, or completed.
                </p>

            </div>

            <div class="card">

                <div class="icon"></div>

                <h3>Camp Details</h3>

                <p>
                    View health camp dates, locations,
                    timings and available registration details.
                </p>

            </div>

        </div>

    </section>

    <section class="cta">

        <h2>Take a Step Towards Better Health</h2>

        <p>
            Find an upcoming health camp and register today.
        </p>

        <a class="button" href="camp-details.php">
            Explore Health Camps
        </a>

    </section>

</main>

<footer>

    <p>
        Smart Community Health Camp Monitoring System
    </p>

    <p>
        Digital Healthcare Management for Everyone
    </p>

</footer>

<script src="script.js"></script>

</body>

</html>
