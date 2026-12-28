import java.io.IOException;
import java.util.List;

public class OpenEdxLms implements Lms {
    private final String url;

    public OpenEdxLms(String url) {
        this.url = url;
    }

    public String getName() {
        return "Open edX";
    }

    public List<String> getCourses() throws LmsException {
        String answer;
        try {
            answer = Net.get(url + "/api/courses/v1/courses/?page_size=100");
        } catch (IOException e) {
            throw new LmsException(e.getMessage() == null ? "no connection" : e.getMessage());
        } catch (IllegalArgumentException e) {
            throw new LmsException("bad address");
        }
        if (!answer.contains("\"results\"")) throw new LmsException("unexpected answer");
        return Net.values(answer, "name");
    }
}
