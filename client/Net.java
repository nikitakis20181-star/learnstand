import java.io.IOException;
import java.net.URI;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.time.Duration;
import java.util.ArrayList;
import java.util.List;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

// Готовый помощник, менять не нужно. Умеет сходить по адресу и достать поля из ответа.
public class Net {
    // Возвращает текст ответа. Если сервер недоступен или ответил ошибкой, бросает IOException.
    public static String get(String url) throws IOException {
        try {
            HttpClient client = HttpClient.newBuilder().connectTimeout(Duration.ofSeconds(5))
                    .followRedirects(HttpClient.Redirect.NORMAL).build();
            HttpRequest request = HttpRequest.newBuilder(URI.create(url)).timeout(Duration.ofSeconds(20)).build();
            HttpResponse<String> response = client.send(request, HttpResponse.BodyHandlers.ofString());
            if (response.statusCode() != 200) throw new IOException("HTTP " + response.statusCode());
            return response.body();
        } catch (InterruptedException e) {
            Thread.currentThread().interrupt();
            throw new IOException("interrupted");
        }
    }

    // Все значения поля: values("[{\"name\":\"A\"},{\"name\":\"B\"}]", "name") вернёт A и B.
    public static List<String> values(String json, String field) {
        List<String> found = new ArrayList<>();
        Matcher m = Pattern.compile("\"" + field + "\"\\s*:\\s*\"((?:\\\\.|[^\"\\\\])*)\"").matcher(json);
        while (m.find()) found.add(unescape(m.group(1)));
        return found;
    }

    private static String unescape(String s) {
        StringBuilder out = new StringBuilder();
        for (int i = 0; i < s.length(); i++) {
            char c = s.charAt(i);
            if (c != '\\') { out.append(c); continue; }
            char next = s.charAt(++i);
            if (next == 'u') { out.append((char) Integer.parseInt(s.substring(i + 1, i + 5), 16)); i += 4; }
            else if (next == 'n') out.append('\n');
            else if (next == 't') out.append('\t');
            else out.append(next);
        }
        return out.toString();
    }
}
