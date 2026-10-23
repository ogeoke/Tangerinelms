#!/bin/bash
cd "$(dirname "$0")"
echo "Starting the Tangerine AI preview. The first time takes a few minutes."
echo "When you see Ready, open http://localhost:8080 in your browser."
docker compose up --build
