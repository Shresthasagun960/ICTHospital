# How to Run ICTHospital on Your Computer (Windows)

Follow the steps in order. It takes about 20 minutes. You only need to do Steps 1–5 **once**.

---

## Step 1 – Unzip the project

1. Right-click the ZIP file → **Extract All…** → **Extract**.
2. Move the folder **ICTHospital-main** to `C:\` so it is easy to find.
   Final location: `C:\ICTHospital-main`

## Step 2 – Install Laragon (gives you everything the project needs)

1. Open your browser and go to: **https://laragon.org/download**
2. Download **Laragon Full** and run the installer.
3. Click **Next** on every screen until it finishes. Keep the default choices.
4. Open **Laragon** from the Start menu.
5. Click the big **Start All** button. Wait until you see **Apache** and **MySQL** shown as running (green).

## Step 3 – Create the database

1. In the Laragon window, click **Database** (button on the right side). A program called *HeidiSQL* opens.
2. If it asks for a session, select the one named **Laragon** and click **Open**.
3. In the left panel, right-click on **Laragon** (the top item) → **Create new** → **Database**.
4. Type the name **icthospital** (all small letters) → click **OK**.
5. Close HeidiSQL.

## Step 4 – Open the project in VS Code and fix one file

1. Open **VS Code**.
2. Click **File → Open Folder…** → choose `C:\ICTHospital-main` → **Select Folder**.
   (If it asks "Do you trust the authors?", click **Yes, I trust**.)
3. In the left list, click the file named **.env**.
4. Find these three lines (near the middle) and change them **exactly** like this:

   | Find this line   | Change it to        |
   |------------------|---------------------|
   | `DB_PORT=3307`   | `DB_PORT=3306`      |
   | `DB_USERNAME=root` | leave as it is     |
   | `DB_PASSWORD=root` | `DB_PASSWORD=`  (leave empty after the `=`) |

5. Press **Ctrl + S** to save.

## Step 5 – Set up the data (type commands)

1. Go back to the **Laragon** window. Right-click anywhere on it → **Terminal**.
   (Or click the **Terminal** button.) A black window opens.
2. Type this, then press **Enter**:

   ```
   cd C:\ICTHospital-main
   ```
3. Type this, press **Enter**, and wait until it stops (1–2 minutes):

   ```
   php artisan migrate --seed
   ```
   If it asks *"Do you really wish to run this command?"*, type **yes** and press Enter.
4. *(Optional but recommended)* Load sample patients and doctors so the system is not empty:

   ```
   php artisan db:seed --class=DemoDataSeeder
   ```

## Step 6 – Start the website

In the same black window, type this and press **Enter**:

```
php artisan serve
```

You will see: `Server running on [http://127.0.0.1:8000]`.
**Leave this black window open** – closing it stops the website.

## Step 7 – Open and log in

1. Open Chrome or Edge and go to: **http://127.0.0.1:8000**
2. Log in with:
   - **Username:** `admin`
   - **Password:** `123456`

🎉 You are in!

---

## Next time you want to use it (only 3 steps)

1. Open **Laragon** → click **Start All**.
2. Right-click Laragon → **Terminal**, then type:
   ```
   cd C:\ICTHospital-main
   php artisan serve
   ```
3. Open **http://127.0.0.1:8000** in your browser.

To stop: click the black window and press **Ctrl + C**, then click **Stop All** in Laragon.

---

## Something went wrong?

| Problem | What to do |
|---------|------------|
| `php is not recognized` | You are not in the Laragon terminal. Open it from Laragon (right-click → Terminal). |
| `Access denied for user 'root'` or `Connection refused` | Laragon's MySQL is not running (click **Start All**), or Step 4 was not saved. |
| `Unknown database 'icthospital'` | Redo Step 3. |
| Page says "This site can't be reached" | The black window from Step 6 was closed. Run `php artisan serve` again. |
| "Port 8000 already in use" | Run `php artisan serve --port=8080` and open **http://127.0.0.1:8080** |

**Important:** change the admin password after your first login.
