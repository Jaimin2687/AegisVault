# AegisVault - Secure Password Manager

## Short Description

**AegisVault** is a secure password manager that encrypts all credentials with AES-256-CBC and stores them efficiently using a 1000-slot HashTable. Built from scratch with custom data structures (Trie, Stack, Queue), it offers instant search, undo functionality, and real-time activity tracking. All passwords are encrypted, categorized, can be favorited, and backed up securely.

---

## Full Description

A **security-first password manager** built with custom data structures and AES-256-CBC encryption. AegisVault demonstrates advanced computer science concepts including HashTables, Tries, Stacks, Queues, and cryptographic best practices.

---

## 🔐 Key Features

### Security
- **AES-256-CBC Encryption**: Military-grade encryption for all passwords
- **Bcrypt Authentication**: 2^10 iterations, 16-byte salt for password hashing
- **Random IV**: Unique initialization vectors prevent identical plaintexts from producing identical ciphertexts
- **Session Management**: Automatic key derivation and encryption key storage in session

### Functionality
- ✅ **Create** passwords with strength validation
- ✅ **Read** stored credentials with activity tracking
- ✅ **Update** existing credentials
- ✅ **Delete** with undo capability (Stack LIFO)
- ✅ **Search** via Trie-based prefix/fuzzy matching
- ✅ **Organize** credentials into groups
- ✅ **Favorites** for quick access
- ✅ **Generate** random passwords with entropy calculation
- ✅ **Activity Timeline** tracks all actions (create, edit, delete, copy, favorite, access)

### Data Structures
- **HashTable** (1000 slots): O(1) credential lookup with separate chaining collisions
- **Trie**: O(k·m) prefix/fuzzy search across all credentials
- **Stack**: O(1) undo buffer (max 50 items, LIFO eviction)
- **Queue**: O(1) recent activity tracking (circular, max 20 items)
- **Sorting**: QuickSort/MergeSort/BubbleSort for credential organization

---

## 🏗️ Architecture

### System Flow
```
User Input
    ↓
dashboard.php (API Backend)
    ↓
CredentialManager (Facade Pattern)
    ↓
HashTable/Trie/Stack/Queue/Sorting
    ↓
Encryption.php (AES-256-CBC)
    ↓
vault.enc (Encrypted Storage)
```

### File Structure
```
AegisVault/
├── dashboard.php          # Main API backend
├── dashboard.html/css/js  # Frontend UI & logic
├── login.php/html/css/js  # Authentication
├── register.php/html/css/js # User registration
├── logout.php             # Session termination
├── explain.md             # Architecture documentation
├── includes/
│   ├── HashTable.php      # 1000-slot hash table (separate chaining)
│   ├── Trie.php           # Prefix/fuzzy search engine
│   ├── Stack.php          # Undo buffer (max 50)
│   ├── Queue.php          # Activity tracking (max 20)
│   ├── CredentialManager.php # Facade orchestrating all structures
│   ├── Encryption.php     # AES-256-CBC encryption/decryption
│   ├── Auth.php           # Bcrypt authentication
│   ├── Database.php       # MySQL connection
│   ├── ActivityLog.php    # Activity serialization/deserialization
│   ├── PasswordGenerator.php # Entropy-based generation
│   └── Sorting.php        # QuickSort/MergeSort/BubbleSort
├── data/
│   └── <md5(username)>/
│       └── vault.enc      # Encrypted credentials (AES-256-CBC)
```

---

## 🔒 Security Details

### Encryption Algorithm: AES-256-CBC

**How It Works**:
```
Encryption:
  1. Generate random 16-byte IV
  2. Derive 256-bit key from user password (Bcrypt)
  3. Split plaintext into 16-byte blocks
  4. Encrypt each block using AES with previous ciphertext
  5. Concatenate: IV || ciphertext
  6. Base64-encode for storage

Decryption:
  1. Base64-decode stored data
  2. Extract first 16 bytes as IV
  3. Retrieve 256-bit key from session
  4. Decrypt remaining ciphertext using AES-CBC
  5. Return original plaintext
```

**Where Used**:
- **Vault File**: All credentials JSON encrypted before storage in `vault.enc`
- **Password Fields**: Individual passwords encrypted with AES-256-CBC
- **Session Data**: User data encrypted during persistence

**Security Properties**:
- **Key Space**: 2^256 possible keys (~10^21 years to brute-force)
- **Confidentiality**: NIST-approved, no known plaintext attacks
- **IV Uniqueness**: Random IV prevents pattern recognition
- **Key Derivation**: Bcrypt prevents password guessing attacks

### Authentication Flow
```
1. User enters password
2. Bcrypt hash computed (2^10 iterations, 16-byte salt)
3. Hash compared with database
4. If match: session created, encryption key derived
5. Encryption key stored in $_SESSION['encryption_key']
6. Credentials loaded and decrypted for this session
```

---

## 📊 Data Structures & Complexity

### HashTable (Credential Store)
```
Size: 1000 slots
Hashing: Polynomial rolling hash % 1000
Collision Handling: Separate chaining (array per slot)
Load Factor: count / 1000 (rehash at λ > 0.75)
```

**Operations**:
| Operation | Complexity | Details |
|-----------|-----------|---------|
| Add | O(1) avg | Hash → find slot → append |
| Get | O(1) avg | Hash → linear search chain |
| Update | O(1) avg | Get old → delete → add new |
| Delete | O(1) avg | Hash → remove from chain |
| Search All | O(k) | Iterate all slots |

**Hash Function**:
```php
hash = (hash * 31 + ord(char)) % 1000
// Ensures all slots 0-999 have uniform distribution
// Example: md5('Gmail') → Slot 450
```

### Trie (Search Engine)
```
Complexity: O(k·m) where k=credentials, m=avg name length
Purpose: Prefix/fuzzy matching across service names
Example: "Gm" finds ["Gmail", "Gmail2", "Gmail Work"]
```

### Stack (Undo Buffer)
```
Max Size: 50 items
Operations: Push (add), Pop (remove), Peek (view)
Complexity: O(1) all operations
Eviction: LIFO (Last-In-First-Out)
Use Case: Recover deleted credentials
```

### Queue (Activity Tracking)
```
Max Size: 20 items (circular)
Operations: Enqueue (add), Dequeue (remove), Peek (view)
Complexity: O(1) all operations
Eviction: FIFO (First-In-First-Out)
Activity Types: 8 (create, edit, delete, favorite, unfavorite, copy, access, restore)
```

---

## 🎯 Credential Object Structure

Each credential stored in HashTable contains:

```php
[
    'service' => 'Gmail',              // Service name (key)
    'username' => 'user@gmail.com',    // Login username
    'password' => 'AES_ENCRYPTED',     // Encrypted password
    'group' => 'Personal',             // Organization category
    'url' => 'https://gmail.com',      // Login URL
    'notes' => 'Work account',         // User notes
    'favorite' => true,                // Starred status
    'dateAdded' => 1699564800,         // Unix timestamp
    'lastModified' => 1699564800,      // Unix timestamp
    'accessCount' => 5                 // View counter
]
```

**Storage Size**: ~300-500 bytes per credential (after encryption)

---

## 📡 API Endpoints

### Authentication
- `POST /login.php` - User login with Bcrypt validation
- `POST /register.php` - New user registration
- `GET /logout.php` - Session termination

### Credentials
- `POST /dashboard.php?action=add_credential` - Create new credential
- `POST /dashboard.php?action=get_credential&service=Gmail` - Retrieve credential
- `POST /dashboard.php?action=search&query=Gm` - Search credentials
- `POST /dashboard.php?action=update_credential` - Update existing
- `POST /dashboard.php?action=delete_credential&service=Gmail` - Delete credential
- `POST /dashboard.php?action=toggle_favorite&service=Gmail` - Toggle favorite status
- `POST /dashboard.php?action=generate_password` - Generate random password
- `POST /dashboard.php?action=undo_delete` - Recover deleted credential

### Activity
- `GET /dashboard.php?action=get_activities&limit=15` - Get recent activities
- All credential operations logged with timestamps and action types

---

## 🚀 Getting Started

### Prerequisites
- PHP 7.4+
- MySQL/MariaDB
- XAMPP or similar PHP environment

### Installation

1. **Extract AegisVault**:
   ```bash
   unzip AegisVault.zip -d /Applications/XAMPP/xamppfiles/htdocs/
   ```

2. **Create Database**:
   ```sql
   CREATE DATABASE aegisvault;
   USE aegisvault;
   
   CREATE TABLE users (
       id INT PRIMARY KEY AUTO_INCREMENT,
       username VARCHAR(50) UNIQUE,
       email VARCHAR(100) UNIQUE,
       password_hash VARCHAR(255),
       created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
   );
   ```

3. **Configure Database** (in `includes/Database.php`):
   ```php
   private $host = 'localhost';
   private $db = 'aegisvault';
   private $user = 'root';
   private $pass = '';
   ```

4. **Start XAMPP**:
   - Start Apache and MySQL services
   - Navigate to `http://localhost/AegisVault/login.php`

### First Time Setup

1. **Register**: Create new account at `/AegisVault/register.php`
2. **Login**: Use credentials at `/AegisVault/login.php`
3. **Add Credential**: Click "Add New" and enter details
4. **View Activities**: Check "Recent Signal Traffic" timeline
5. **Search**: Use search bar for prefix matching

---

## 📝 Usage Examples

### Add a Credential
```javascript
// JavaScript frontend
const credential = {
    service: 'Gmail',
    username: 'user@gmail.com',
    password: 'MySecurePass123!',
    group: 'Personal',
    url: 'https://gmail.com',
    notes: 'Work account',
    favorite: false
};

fetch('/AegisVault/dashboard.php?action=add_credential', {
    method: 'POST',
    body: JSON.stringify(credential)
});
// Activity logged automatically as 'created'
```

### Search Credentials
```javascript
// Trie-based prefix search
fetch('/AegisVault/dashboard.php?action=search&query=Gm')
.then(response => response.json())
.then(results => console.log(results));
// Returns: [Gmail, Gmail2, Gmail Work]
```

### Undo Delete
```javascript
// Recover from Stack (max 50 deletions)
fetch('/AegisVault/dashboard.php?action=undo_delete', {
    method: 'POST'
});
// Restores most recently deleted credential
```

---

## 🎓 Learning Objectives

This project demonstrates:

1. **Data Structures**
   - HashTable with collision handling (separate chaining)
   - Trie for efficient search
   - Stack for undo functionality
   - Queue for activity tracking
   - Sorting algorithms (QuickSort, MergeSort)

2. **Cryptography**
   - AES-256-CBC encryption/decryption
   - Bcrypt password hashing
   - Random IV generation
   - Key derivation from passwords

3. **Design Patterns**
   - Facade (CredentialManager)
   - FIFO/LIFO patterns
   - Separate chaining collision handling

4. **Performance Analysis**
   - Big-O complexity for each operation
   - Load factor and rehashing
   - Memory efficiency optimization

---

## 📋 Favorite Feature

**How Favorites Work**:

```
1. User clicks favorite icon
2. Toggle: favorite = !favorite in HashTable
3. Log: Queue.enqueue('favorited'/'unfavorited' action)
4. Save: Activity + credentials persisted to vault.enc
5. Display: Frontend filters by favorite == true
```

**Data Structure Impact**:
- **HashTable**: O(1) lookup and update of favorite field
- **Queue**: Activity logged as 'favorited' or 'unfavorited'
- **Statistics**: `getStats()` counts total favorites
- **Frontend**: Filters credentials by favorite status

---

## 🔍 Recent Activity Tracking

**Activity Types** (8 total):
1. 🟢 **Created** - New credential added
2. 🟡 **Edited** - Credential updated
3. 🔴 **Deleted** - Credential removed
4. 📋 **Copied** - Username/password copied
5. ⭐ **Favorited** - Added to favorites
6. ☆ **Unfavorited** - Removed from favorites
7. 👁️ **Accessed** - Credential viewed
8. 🔄 **Restored** - Deleted credential recovered

**Timeline Display**:
- Real-time updates in dashboard
- Color-coded badges for each action
- Human-readable timestamps ("5m ago", "2h ago")
- Metadata tags (group, username, action details)

---

## 📊 Performance Metrics

### Load Factor & Rehashing
```
Load Factor (λ) = total_credentials / 1000

λ < 0.5:  Excellent (very few collisions)
λ < 0.75: Good performance (O(1) average)
λ ≥ 0.75: Poor performance (triggers rehashing)

Rehashing Process:
- Create new HashTable with 2000 slots
- Re-hash all 1000 credentials
- Update all slot indices
- Maintains O(1) average-case lookup
```

### Storage Efficiency
```
500 credentials:
- Raw JSON: ~150 KB
- After AES-256-CBC encryption: ~200 KB
- After Base64 encoding: ~265 KB
- Memory in HashTable: ~90 KB (with separate chaining overhead)
```

---

## ⚠️ Limitations & Future Improvements

### Current Limitations
- **No Integrity**: CBC mode doesn't authenticate (use AES-256-GCM)
- **Session-Only**: Encryption key stored in session memory
- **Single User**: No multi-user synchronization
- **Manual Backup**: No automatic backup mechanism

### Planned Enhancements
1. **AES-256-GCM**: Add authentication to encryption
2. **Two-Factor Authentication**: SMS/email verification
3. **Cloud Sync**: Cross-device credential synchronization
4. **Biometric Login**: Fingerprint/face recognition
5. **Password Expiry**: Automatic password rotation reminders
6. **Breach Detection**: Check against compromised password databases

---

## 🐛 Troubleshooting

### Activities Not Showing in "Recent Signal Traffic"
1. Ensure credentials have been created/modified
2. Check `data/<md5(username)>/vault.enc` file exists
3. Verify session is active
4. Run diagnostic: `test_activities.php` after login

### Credentials Not Persisting After Logout
1. Verify MySQL connection working
2. Check vault.enc file permissions (644)
3. Ensure database table exists
4. Check encryption key generation

### Hash Collisions Causing Slowdown
1. Check load factor: `getLoadFactor()` < 0.75
2. Manual rehash: `resize(2000)` to double size
3. Monitor via statistics: `getStats()`

---

## 📚 Documentation

- **explain.md** - Detailed architecture, encryption, and data structure documentation
- **CODE_REFERENCE_RECENT_ACTIVITIES.md** - Activity tracking implementation guide
- **RECENT_ACTIVITY_SOLUTION.md** - Activity feature overview
- **QUICK_START_RECENT_ACTIVITY.md** - Quick testing guide

---

## 📄 License

Educational Project - Use for learning purposes

---

## 👤 Author

Developed as a password manager demonstrating advanced data structures and cryptographic concepts.

---

## ❓ FAQ

**Q: Is my data safe?**
A: Yes. AES-256-CBC encryption with random IVs protects passwords. Bcrypt hashing protects your master password.

**Q: Can I recover deleted credentials?**
A: Yes, up to 50 deletions using the undo Stack. After 50, older deletions are lost.

**Q: How many credentials can I store?**
A: Efficiently up to 750 (load factor 0.75). After that, HashTable automatically rehashes to 2000 slots.

**Q: What if I forget my password?**
A: No password recovery available. This is intentional - no one can recover your data, including developers.

**Q: Can I export my credentials?**
A: Yes, all credentials are JSON exported before encryption. You can manually export `vault.enc`.

---

**Last Updated**: November 14, 2025
