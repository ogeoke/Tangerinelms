# Tangerine AI preview (on your own computer)

A safe practice copy of the two AI assistants (Knowledge Assistant and Course Assistant) with invented data.
It is not connected to your LMS, your database or the internet, unless you choose a real AI provider.

## One-time setup
1. Install **Docker Desktop** (free): https://www.docker.com/products/docker-desktop . Start it and wait until it says it is running.
2. Unzip this folder somewhere you can find it.

## Start it
- **Windows:** open the folder `tests\preview` and double-click **Start-Preview.bat**.
- **Mac:** open `tests/preview` and double-click **Start-Preview.command** (if the Mac refuses, right-click it, then Open).

The first start takes a few minutes. When the window says **Ready**, open **http://localhost:8080** in your browser.

## What to do
1. On the start page, leave **Demo** selected and press Save. Open the Knowledge Assistant and the Course Assistant, and ask questions.
   The demo AI gives short stand-in answers (marked as demo), but everything else is real: the streaming, the sources, the quiz, the refusals.
2. To try a real AI, choose a provider, paste your own key and a model name, and press Save. Use a key with a spending limit.
   For a model on your own computer (Ollama), choose Ollama and use the address `http://host.docker.internal:11434/v1`.
3. Untick "Show answers as they are written" to see the old, all-at-once behaviour.

## Stop it
Press Ctrl+C in the window, or close it. Your keys are kept only inside the running preview and disappear when it stops.

## What this does not cover
Admin Insights and the Course Creator need the full LMS with logins, so they are not in this preview.
