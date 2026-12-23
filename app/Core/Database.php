<?php
/**
 * Database class - Quản lý kết nối database với cache
 * Class này sử dụng Singleton pattern để đảm bảo chỉ có một kết nối database trong toàn ứng dụng
 * Được bổ sung cơ chế caching để tăng hiệu suất
 */
class Database 
{
    // Instance của class
    private static $instance = null;
    
    // PDO connection
    private $connection;
    
    // Cache cho query results
    private static $queryCache = [];
    private $cachingEnabled = true;
    private $cacheLifetime = 300; // 5 phút
    private $cachePrefix = 'db_cache_';
    
    /**
     * Khởi tạo kết nối PDO hoặc tái sử dụng kết nối đã tạo trong cùng request.
     */
    private function __construct(?PDO $existingConnection = null)
    {
        if ($existingConnection instanceof PDO) {
            $this->connection = $existingConnection;
            return;
        }
        try {
            if (function_exists('resolveDbConfig')) {
                $dbConfig = resolveDbConfig();
                $host = $dbConfig['host'];
                $port = $dbConfig['port'];
                $dbname = $dbConfig['name'];
                $username = $dbConfig['user'];
                $password = $dbConfig['pass'];
                $charset = $dbConfig['charset'];
                $options = function_exists('buildDbPdoOptions')
                    ? buildDbPdoOptions($dbConfig, false)
                    : [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                        PDO::ATTR_PERSISTENT => false
                    ];
            } else {
                $host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? 'localhost');
                $port = getenv('DB_PORT') ?: ($_ENV['DB_PORT'] ?? $_SERVER['DB_PORT'] ?? '3306');
                $dbname = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? $_SERVER['DB_NAME'] ?? 'muabandocu');
                $username = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? $_SERVER['DB_USER'] ?? 'root');
                $password = getenv('DB_PASS') ?: ($_ENV['DB_PASS'] ?? $_SERVER['DB_PASS'] ?? '');
                $charset = getenv('DB_CHARSET') ?: ($_ENV['DB_CHARSET'] ?? $_SERVER['DB_CHARSET'] ?? 'utf8mb4');
                $options = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_PERSISTENT => false
                ];
            }

            // DSN
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";
            
            // Tạo connection
            $this->connection = new PDO($dsn, $username, $password, $options);
            
        } catch (PDOException $e) {
            error_log('Database Connection Error: ' . $e->getMessage());
            $appEnv = function_exists('getConfig') ? getConfig('APP_ENV', 'development') : (getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? 'development'));
            if (strtolower((string) $appEnv) === 'production') {
                throw new Exception('Kết nối cơ sở dữ liệu thất bại.');
            }
            throw new Exception('Kết nối database thất bại: ' . $e->getMessage());
        }
    }
    
    /**
     * Tái sử dụng kết nối PDO hiện có cho singleton Database trong cùng request.
     */
    public static function adoptConnection(PDO $pdo): self
    {
        if (self::$instance === null) {
            self::$instance = new self($pdo);
        }
        return self::$instance;
    }

    /**
     * Singleton pattern - Lấy instance
     */
    public static function getInstance() 
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Lấy connection
     */
    public function getConnection() 
    {
        return $this->connection;
    }
    
    /**
     * Thực hiện prepared statement với caching
     */
    public function query($query, $params = [], $useCache = true) 
    {
        if ($useCache && $this->cachingEnabled) {
            $cacheKey = $this->generateCacheKey($query, $params);
            
            // Kiểm tra cache
            $cachedResult = $this->getFromCache($cacheKey);
            if ($cachedResult !== null) {
                return $cachedResult;
            }
        }
        
        // Thực thi query
        $stmt = $this->connection->prepare($query);
        $stmt->execute($params);
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Lưu vào cache
        if ($useCache && $this->cachingEnabled) {
            $this->saveToCache($cacheKey, $result);
        }
        
        return $result;
    }
    
    /**
     * Thực hiện query và chỉ trả về một dòng kết quả
     */
    public function queryOne($query, $params = [], $useCache = true) 
    {
        if ($useCache && $this->cachingEnabled) {
            $cacheKey = $this->generateCacheKey($query, $params, '_one');
            
            // Kiểm tra cache
            $cachedResult = $this->getFromCache($cacheKey);
            if ($cachedResult !== null) {
                return $cachedResult;
            }
        }
        
        // Thực thi query
        $stmt = $this->connection->prepare($query);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Lưu vào cache
        if ($useCache && $this->cachingEnabled) {
            $this->saveToCache($cacheKey, $result);
        }
        
        return $result;
    }
    
    /**
     * Thực hiện query trả về giá trị đơn
     */
    public function queryValue($query, $params = [], $useCache = true) 
    {
        if ($useCache && $this->cachingEnabled) {
            $cacheKey = $this->generateCacheKey($query, $params, '_value');
            
            // Kiểm tra cache
            $cachedResult = $this->getFromCache($cacheKey);
            if ($cachedResult !== null) {
                return $cachedResult;
            }
        }
        
        // Thực thi query
        $stmt = $this->connection->prepare($query);
        $stmt->execute($params);
        $result = $stmt->fetchColumn();
        
        // Lưu vào cache
        if ($useCache && $this->cachingEnabled) {
            $this->saveToCache($cacheKey, $result);
        }
        
        return $result;
    }
    
    /**
     * Thực hiện update/insert/delete (không cache)
     */
    public function execute($query, $params = []) 
    {
        $stmt = $this->connection->prepare($query);
        $stmt->execute($params);
        return $stmt->rowCount();
    }
    
    /**
     * Lấy last insert ID
     */
    public function lastInsertId() 
    {
        return $this->connection->lastInsertId();
    }
    
    /**
     * Bắt đầu transaction
     */
    public function beginTransaction() 
    {
        return $this->connection->beginTransaction();
    }
    
    /**
     * Commit transaction
     */
    public function commit() 
    {
        return $this->connection->commit();
    }
    
    /**
     * Rollback transaction
     */
    public function rollback() 
    {
        return $this->connection->rollBack();
    }
    
    /**
     * Xóa cache cho query cụ thể
     */
    public function invalidateCache($query, $params = []) 
    {
        $cacheKey = $this->generateCacheKey($query, $params);
        unset(self::$queryCache[$cacheKey]);
    }
    
    /**
     * Xóa toàn bộ cache
     */
    public function clearCache() 
    {
        self::$queryCache = [];
    }
    
    /**
     * Bật/tắt caching
     */
    public function enableCaching($enabled = true) 
    {
        $this->cachingEnabled = $enabled;
        return $this;
    }
    
    /**
     * Thiết lập thời gian cache
     */
    public function setCacheLifetime($seconds) 
    {
        $this->cacheLifetime = $seconds;
        return $this;
    }
    
    /**
     * Tạo cache key từ query và params
     */
    private function generateCacheKey($query, $params, $suffix = '') 
    {
        return $this->cachePrefix . md5($query . json_encode($params)) . $suffix;
    }
    
    /**
     * Lấy data từ cache
     */
    private function getFromCache($key) 
    {
        if (isset(self::$queryCache[$key])) {
            $cacheData = self::$queryCache[$key];
            
            // Kiểm tra xem cache có hết hạn chưa
            if ($cacheData['expires'] > time()) {
                return $cacheData['data'];
            }
            
            // Cache đã hết hạn, xóa đi
            unset(self::$queryCache[$key]);
        }
        
        return null;
    }
    
    /**
     * Lưu data vào cache
     */
    private function saveToCache($key, $data) 
    {
        self::$queryCache[$key] = [
            'data' => $data,
            'expires' => time() + $this->cacheLifetime
        ];
    }
} 