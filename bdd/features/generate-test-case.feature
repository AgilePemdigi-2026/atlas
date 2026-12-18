# language: id
Fitur: Generate test case

  Skenario: Menghasilkan dan mengunduh script dari test case yang valid
    Dengan saya adalah pengguna baru yang sudah masuk
    Ketika saya membuat test case "Register Success"
    Dan saya mengisi user story, user story scenario, dan base URL
    Dan saya menyimpan user story
    Dan saya mengisi semua Initial URL dengan URL target
    Dan saya menekan tombol "Continue & Generate"
    Maka saya melihat pesan "Script generated successfully"
    Dan script yang dihasilkan memuat "from selenium import webdriver" dan URL target
    Dan script dapat diunduh sebagai file Python

  Skenario: Generate ditolak ketika kredensial LLM tidak valid
    Dengan saya adalah pengguna baru yang sudah masuk
    Ketika saya mengatur API key LLM yang tidak valid di profil
    Dan saya membuat test case "Generate ditolak"
    Dan saya mengisi user story, user story scenario, dan base URL
    Dan saya menyimpan user story
    Dan saya mengisi semua Initial URL dengan URL target
    Dan saya menekan tombol "Continue & Generate"
    Maka saya melihat pesan "Test generation failed because the service is unavailable."
    Dan tidak ada script yang berhasil dibuat
