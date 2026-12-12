import UIKit
import WebKit
import QuickLook

/// 澳門工程管理網站 iOS App：WKWebView 外殼，支持上傳、下載預覽、返回手勢、下拉刷新、離線重試與服務器設置
class WebViewController: UIViewController {
    static let defaultURL = "https://smopro.net/pm/"
    static let serverURLKey = "pm_server_url"

    private var webView: WKWebView!
    private let progressView = UIProgressView(progressViewStyle: .bar)
    private let refreshControl = UIRefreshControl()
    private var progressObservation: NSKeyValueObservation?
    private var lastFailedURL: URL?
    private var downloadDestinations: [ObjectIdentifier: URL] = [:]
    private var previewFileURL: URL?

    private var homeURLString: String {
        UserDefaults.standard.string(forKey: Self.serverURLKey) ?? Self.defaultURL
    }

    private var homeURL: URL {
        URL(string: homeURLString) ?? URL(string: Self.defaultURL)!
    }

    override func viewDidLoad() {
        super.viewDidLoad()
        view.backgroundColor = .systemBackground

        setupWebView()
        setupProgressView()
        loadHome()
    }

    deinit {
        progressObservation?.invalidate()
    }

    private func setupWebView() {
        let config = WKWebViewConfiguration()
        config.websiteDataStore = .default()
        config.applicationNameForUserAgent = "PMApp/1.0"
        config.allowsInlineMediaPlayback = true
        config.mediaTypesRequiringUserActionForPlayback = []
        config.defaultWebpagePreferences.allowsContentJavaScript = true
        config.preferences.javaScriptCanOpenWindowsAutomatically = true

        webView = WKWebView(frame: .zero, configuration: config)
        webView.translatesAutoresizingMaskIntoConstraints = false
        webView.navigationDelegate = self
        webView.uiDelegate = self
        webView.allowsBackForwardNavigationGestures = true
        webView.scrollView.bounces = true

        refreshControl.addTarget(self, action: #selector(handlePullToRefresh), for: .valueChanged)
        webView.scrollView.refreshControl = refreshControl

        view.addSubview(webView)
        NSLayoutConstraint.activate([
            webView.topAnchor.constraint(equalTo: view.safeAreaLayoutGuide.topAnchor),
            webView.leadingAnchor.constraint(equalTo: view.safeAreaLayoutGuide.leadingAnchor),
            webView.trailingAnchor.constraint(equalTo: view.safeAreaLayoutGuide.trailingAnchor),
            webView.bottomAnchor.constraint(equalTo: view.safeAreaLayoutGuide.bottomAnchor)
        ])

        progressObservation = webView.observe(\.estimatedProgress, options: [.new]) { [weak self] webView, _ in
            guard let self = self else { return }
            let progress = Float(webView.estimatedProgress)
            self.progressView.isHidden = progress >= 1.0
            self.progressView.setProgress(progress >= 1.0 ? 0.0 : progress, animated: progress < 1.0)
        }
    }

    private func setupProgressView() {
        progressView.translatesAutoresizingMaskIntoConstraints = false
        progressView.progressTintColor = UIColor(red: 0x1F / 255.0, green: 0x5E / 255.0, blue: 0xA8 / 255.0, alpha: 1.0)
        progressView.trackTintColor = .clear
        progressView.isHidden = true
        view.addSubview(progressView)
        NSLayoutConstraint.activate([
            progressView.topAnchor.constraint(equalTo: view.safeAreaLayoutGuide.topAnchor),
            progressView.leadingAnchor.constraint(equalTo: view.safeAreaLayoutGuide.leadingAnchor),
            progressView.trailingAnchor.constraint(equalTo: view.safeAreaLayoutGuide.trailingAnchor),
            progressView.heightAnchor.constraint(equalToConstant: 2.5)
        ])
    }

    private func loadHome() {
        lastFailedURL = nil
        webView.load(URLRequest(url: homeURL))
    }

    @objc private func handlePullToRefresh() {
        if let url = webView.url, url.scheme == "http" || url.scheme == "https" {
            webView.reload()
        } else if let failed = lastFailedURL {
            webView.load(URLRequest(url: failed))
        } else {
            loadHome()
        }
    }

    private func showOfflineErrorPage(description: String, failedURL: URL?) {
        lastFailedURL = failedURL ?? lastFailedURL ?? homeURL
        let escaped = description
            .replacingOccurrences(of: "&", with: "&amp;")
            .replacingOccurrences(of: "<", with: "&lt;")
            .replacingOccurrences(of: ">", with: "&gt;")
        let html = """
        <!DOCTYPE html>
        <html>
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <style>
          body { font-family: -apple-system, BlinkMacSystemFont, sans-serif; text-align: center; padding: 80px 24px 40px; color: #333; margin: 0; background: #fff; }
          h3 { font-size: 20px; margin: 0 0 12px; }
          p { margin: 10px 0; font-size: 15px; }
          .err { color: #999; font-size: 12px; word-break: break-word; }
          .btn { display: inline-block; margin-top: 12px; padding: 12px 36px; background: #1F5EA8; color: #fff; border-radius: 6px; text-decoration: none; font-size: 16px; }
          .link { display: inline-block; margin-top: 16px; color: #1F5EA8; text-decoration: none; font-size: 14px; }
        </style>
        </head>
        <body>
          <h3>無法連接服務器</h3>
          <p>請檢查網絡後重試</p>
          <p class="err">\(escaped)</p>
          <p><a class="btn" href="pmapp:retry">重試</a></p>
          <p><a class="link" href="pmapp:settings">修改服務器地址</a></p>
        </body>
        </html>
        """
        webView.loadHTMLString(html, baseURL: nil)
    }

    private func showServerSettings() {
        let alert = UIAlertController(title: "服務器地址", message: nil, preferredStyle: .alert)
        alert.addTextField { textField in
            textField.text = self.homeURLString
            textField.keyboardType = .URL
            textField.autocapitalizationType = .none
            textField.autocorrectionType = .no
            textField.clearButtonMode = .whileEditing
        }
        alert.addAction(UIAlertAction(title: "保存", style: .default) { _ in
            var u = (alert.textFields?.first?.text ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
            if u.isEmpty { u = Self.defaultURL }
            if !u.lowercased().hasPrefix("http://") && !u.lowercased().hasPrefix("https://") {
                u = "https://" + u
            }
            if !u.hasSuffix("/") { u += "/" }
            UserDefaults.standard.set(u, forKey: Self.serverURLKey)
            self.loadHome()
        })
        alert.addAction(UIAlertAction(title: "恢復默認", style: .default) { _ in
            UserDefaults.standard.removeObject(forKey: Self.serverURLKey)
            self.loadHome()
        })
        alert.addAction(UIAlertAction(title: "取消", style: .cancel))
        present(alert, animated: true)
    }

    private func openExternal(_ url: URL) {
        UIApplication.shared.open(url, options: [:]) { success in
            if !success {
                let alert = UIAlertController(title: "無法打開", message: url.absoluteString, preferredStyle: .alert)
                alert.addAction(UIAlertAction(title: "確定", style: .default))
                self.present(alert, animated: true)
            }
        }
    }

    // MARK: - File Download & Preview

    private func prepareDownloadDestination(suggestedFilename: String) -> URL {
        let dir = FileManager.default.temporaryDirectory.appendingPathComponent("PMDownloads", isDirectory: true)
        try? FileManager.default.createDirectory(at: dir, withIntermediateDirectories: true)
        let sanitized = suggestedFilename
            .replacingOccurrences(of: "/", with: "_")
            .replacingOccurrences(of: ":", with: "_")
        let name = sanitized.isEmpty ? "download" : sanitized
        let dest = dir.appendingPathComponent(name)
        if FileManager.default.fileExists(atPath: dest.path) {
            try? FileManager.default.removeItem(at: dest)
        }
        return dest
    }

    private func presentDownloadedFile(_ fileURL: URL) {
        previewFileURL = fileURL
        if QLPreviewController.canPreview(fileURL as QLPreviewItem) {
            let preview = QLPreviewController()
            preview.dataSource = self
            present(preview, animated: true)
        } else {
            let activity = UIActivityViewController(activityItems: [fileURL], applicationActivities: nil)
            if let popover = activity.popoverPresentationController {
                popover.sourceView = view
                popover.sourceRect = CGRect(x: view.bounds.midX, y: view.bounds.midY, width: 1, height: 1)
                popover.permittedArrowDirections = []
            }
            present(activity, animated: true)
        }
    }

    private func showDownloadError(_ error: Error) {
        let alert = UIAlertController(title: "下載失敗", message: error.localizedDescription, preferredStyle: .alert)
        alert.addAction(UIAlertAction(title: "確定", style: .default))
        present(alert, animated: true)
    }

    private func downloadViaURLSession(response: URLResponse) {
        guard let url = response.url else { return }
        let filename = response.suggestedFilename ?? url.lastPathComponent
        webView.configuration.websiteDataStore.httpCookieStore.getAllCookies { [weak self] cookies in
            guard let self = self else { return }
            let config = URLSessionConfiguration.default
            let storage = HTTPCookieStorage()
            cookies.forEach { storage.setCookie($0) }
            config.httpCookieStorage = storage
            let session = URLSession(configuration: config)
            session.downloadTask(with: url) { tempURL, _, error in
                DispatchQueue.main.async {
                    if let error = error {
                        self.showDownloadError(error)
                        return
                    }
                    guard let tempURL = tempURL else { return }
                    let dest = self.prepareDownloadDestination(suggestedFilename: filename)
                    do {
                        try FileManager.default.moveItem(at: tempURL, to: dest)
                        self.presentDownloadedFile(dest)
                    } catch {
                        self.showDownloadError(error)
                    }
                }
            }.resume()
        }
    }
}

// MARK: - WKNavigationDelegate

extension WebViewController: WKNavigationDelegate {
    func webView(
        _ webView: WKWebView,
        decidePolicyFor navigationAction: WKNavigationAction,
        decisionHandler: @escaping (WKNavigationActionPolicy) -> Void
    ) {
        guard let url = navigationAction.request.url else {
            decisionHandler(.allow)
            return
        }
        let abs = url.absoluteString
        if abs.hasPrefix("pmapp:settings") {
            showServerSettings()
            decisionHandler(.cancel)
            return
        }
        if abs.hasPrefix("pmapp:retry") {
            let target = lastFailedURL ?? homeURL
            webView.load(URLRequest(url: target))
            decisionHandler(.cancel)
            return
        }

        let scheme = url.scheme?.lowercased() ?? ""
        if scheme == "http" || scheme == "https" || scheme == "about" || scheme == "blob" || scheme == "data" {
            if #available(iOS 14.5, *), navigationAction.shouldPerformDownload {
                decisionHandler(.download)
                return
            }
            decisionHandler(.allow)
            return
        }

        openExternal(url)
        decisionHandler(.cancel)
    }

    func webView(
        _ webView: WKWebView,
        decidePolicyFor navigationResponse: WKNavigationResponse,
        decisionHandler: @escaping (WKNavigationResponsePolicy) -> Void
    ) {
        let httpResponse = navigationResponse.response as? HTTPURLResponse
        let contentDisposition = httpResponse?.value(forHTTPHeaderField: "Content-Disposition")?.lowercased() ?? ""
        let isAttachment = contentDisposition.contains("attachment")
        let shouldDownload = isAttachment || !navigationResponse.canShowMIMEType

        if shouldDownload {
            if #available(iOS 14.5, *) {
                decisionHandler(.download)
            } else {
                decisionHandler(.cancel)
                downloadViaURLSession(response: navigationResponse.response)
            }
            return
        }
        decisionHandler(.allow)
    }

    @available(iOS 14.5, *)
    func webView(_ webView: WKWebView, navigationAction: WKNavigationAction, didBecome download: WKDownload) {
        download.delegate = self
    }

    @available(iOS 14.5, *)
    func webView(_ webView: WKWebView, navigationResponse: WKNavigationResponse, didBecome download: WKDownload) {
        download.delegate = self
    }

    func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) {
        refreshControl.endRefreshing()
        progressView.isHidden = true
        if let url = webView.url, url.scheme == "http" || url.scheme == "https" {
            lastFailedURL = nil
        }
    }

    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
        handleLoadError(error)
    }

    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) {
        handleLoadError(error)
    }

    private func handleLoadError(_ error: Error) {
        refreshControl.endRefreshing()
        progressView.isHidden = true
        let nsError = error as NSError
        // Ignore cancelled navigations (-999) and WebKit frame load interrupted (102, e.g. download/external app)
        if nsError.domain == NSURLErrorDomain && nsError.code == NSURLErrorCancelled { return }
        if nsError.domain == "WebKitErrorDomain" && nsError.code == 102 { return }
        let failedURL = nsError.userInfo[NSURLErrorFailingURLErrorKey] as? URL
        showOfflineErrorPage(description: error.localizedDescription, failedURL: failedURL)
    }
}

// MARK: - WKDownloadDelegate

@available(iOS 14.5, *)
extension WebViewController: WKDownloadDelegate {
    func download(
        _ download: WKDownload,
        decideDestinationUsing response: URLResponse,
        suggestedFilename: String,
        completionHandler: @escaping (URL?) -> Void
    ) {
        let dest = prepareDownloadDestination(suggestedFilename: suggestedFilename)
        downloadDestinations[ObjectIdentifier(download)] = dest
        completionHandler(dest)
    }

    func downloadDidFinish(_ download: WKDownload) {
        let key = ObjectIdentifier(download)
        guard let fileURL = downloadDestinations.removeValue(forKey: key) else { return }
        presentDownloadedFile(fileURL)
    }

    func download(_ download: WKDownload, didFailWithError error: Error, resumeData: Data?) {
        downloadDestinations.removeValue(forKey: ObjectIdentifier(download))
        showDownloadError(error)
    }
}

// MARK: - WKUIDelegate

extension WebViewController: WKUIDelegate {
    func webView(
        _ webView: WKWebView,
        createWebViewWith configuration: WKWebViewConfiguration,
        for navigationAction: WKNavigationAction,
        windowFeatures: WKWindowFeatures
    ) -> WKWebView? {
        if navigationAction.targetFrame == nil, let url = navigationAction.request.url {
            let scheme = url.scheme?.lowercased() ?? ""
            if scheme == "http" || scheme == "https" {
                webView.load(navigationAction.request)
            } else {
                openExternal(url)
            }
        }
        return nil
    }

    func webView(
        _ webView: WKWebView,
        runJavaScriptAlertPanelWithMessage message: String,
        initiatedByFrame frame: WKFrameInfo,
        completionHandler: @escaping () -> Void
    ) {
        let alert = UIAlertController(title: nil, message: message, preferredStyle: .alert)
        alert.addAction(UIAlertAction(title: "確定", style: .default) { _ in completionHandler() })
        present(alert, animated: true)
    }

    func webView(
        _ webView: WKWebView,
        runJavaScriptConfirmPanelWithMessage message: String,
        initiatedByFrame frame: WKFrameInfo,
        completionHandler: @escaping (Bool) -> Void
    ) {
        let alert = UIAlertController(title: nil, message: message, preferredStyle: .alert)
        alert.addAction(UIAlertAction(title: "取消", style: .cancel) { _ in completionHandler(false) })
        alert.addAction(UIAlertAction(title: "確定", style: .default) { _ in completionHandler(true) })
        present(alert, animated: true)
    }

    func webView(
        _ webView: WKWebView,
        runJavaScriptTextInputPanelWithPrompt prompt: String,
        defaultText: String?,
        initiatedByFrame frame: WKFrameInfo,
        completionHandler: @escaping (String?) -> Void
    ) {
        let alert = UIAlertController(title: nil, message: prompt, preferredStyle: .alert)
        alert.addTextField { $0.text = defaultText }
        alert.addAction(UIAlertAction(title: "取消", style: .cancel) { _ in completionHandler(nil) })
        alert.addAction(UIAlertAction(title: "確定", style: .default) { _ in
            completionHandler(alert.textFields?.first?.text)
        })
        present(alert, animated: true)
    }
}

// MARK: - QLPreviewControllerDataSource

extension WebViewController: QLPreviewControllerDataSource {
    func numberOfPreviewItems(in controller: QLPreviewController) -> Int {
        previewFileURL == nil ? 0 : 1
    }

    func previewController(_ controller: QLPreviewController, previewItemAt index: Int) -> QLPreviewItem {
        previewFileURL! as QLPreviewItem
    }
}
